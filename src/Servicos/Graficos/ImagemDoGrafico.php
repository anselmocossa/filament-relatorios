<?php

declare(strict_types=1);

namespace Filament\Reports\Servicos\Graficos;

use Dompdf\Dompdf;
use RuntimeException;

/**
 * Desenha o gráfico de um bloco de relatório em PNG (GD + FreeType), para o
 * PDF: o dompdf não corre JavaScript, por isso o Chart.js do ecrã não serve,
 * e a imagem rasteriza-se no servidor, sem Chrome nem serviços de fora.
 * Sem acesso à base de dados: recebe só o contrato `grafico`.
 * Não é `final` para se poder trocar a instância no contentor.
 *
 * Desenha numa tela com o dobro do tamanho e reduz no fim: é a redução que
 * suaviza as arestas. O antialias do GD fica desligado: com ele ligado o GD
 * ignora a espessura das linhas e a linha do gráfico saía com meio pixel.
 * As letras estão medidas para a imagem ocupar a largura útil de um A4 e
 * sair impressa a cerca de 8 pt; as margens medem-se pelo texto real.
 */
class ImagemDoGrafico
{
    private const TIPOS = ['coluna', 'barra', 'linha', 'queijo', 'donut', 'misto'];

    private const MAX_CATEGORIAS = 60;

    private const MAX_FATIAS = 8;

    private const ROTULO_MAX = 18;

    /** As legendas têm a linha toda: cortam mais tarde que os rótulos dos eixos. */
    private const ROTULO_LEGENDA_MAX = 34;

    /** Acima disto os rótulos de categoria mostram-se um em cada N. */
    private const MAX_ROTULOS_VISIVEIS = 30;

    private const ESCALA = 2;

    /** Tamanhos de letra em pontos GD, antes da escala. */
    private const LETRA_EIXO = 19;

    private const LETRA_CATEGORIA = 19;

    private const LETRA_CATEGORIA_INCLINADA = 16;

    private const LETRA_LEGENDA = 18;

    private const LETRA_RODAPE = 17;

    /**
     * @param  array{tipo?: string, rotulos?: list<string>, series?: list<array{nome?: string, valores?: list<float|int|null>}>}  $grafico
     * @return array{tipo: string, rotulos: list<string>, series: list<array{nome: string, valores: list<float>}>, legenda: ?string}
     */
    public function prepararDados(array $grafico): array
    {
        $tipo = (string) ($grafico['tipo'] ?? 'coluna');
        if (! in_array($tipo, self::TIPOS, true)) {
            $tipo = 'coluna';
        }

        $rotulos = array_map(
            fn (mixed $r): string => $this->sanitizar((string) $r),
            array_values($grafico['rotulos'] ?? []),
        );

        $series = [];
        foreach ($grafico['series'] ?? [] as $serie) {
            $valores = [];
            foreach ($rotulos as $i => $_) {
                $valor = $serie['valores'][$i] ?? null;
                $valores[] = $valor === null ? 0.0 : (float) $valor;
            }
            $series[] = [
                'nome' => $this->sanitizar((string) ($serie['nome'] ?? 'Valor')),
                'valores' => $valores,
            ];
        }

        $legenda = null;

        if (in_array($tipo, ['queijo', 'donut'], true)) {
            [$rotulos, $series, $legenda] = $this->reduzirQueijo($rotulos, $series);
        } elseif (count($rotulos) > self::MAX_CATEGORIAS) {
            $total = count($rotulos);
            $rotulos = array_slice($rotulos, 0, self::MAX_CATEGORIAS);
            $series = array_map(function (array $serie): array {
                $serie['valores'] = array_slice($serie['valores'], 0, self::MAX_CATEGORIAS);

                return $serie;
            }, $series);
            $legenda = 'A mostrar 60 de '.$total.' categorias';
        }

        return [
            'tipo' => $tipo,
            'rotulos' => $rotulos,
            'series' => $series,
            'legenda' => $legenda,
        ];
    }

    /**
     * @param  array{tipo?: string, rotulos?: list<string>, series?: list<array{nome?: string, valores?: list<float|int|null>}>}  $grafico
     */
    public function png(array $grafico): ?string
    {
        $dados = $this->prepararDados($grafico);

        if ($dados['rotulos'] === [] || $this->todosZero($dados['series'])) {
            return null;
        }

        $this->assertarFonte();

        // 2,5:1 para todos os tipos: à largura útil do A4 cabem 3 gráficos por
        // página, e o queijo/donut fica centrado com a legenda ao lado.
        $outW = 1600;
        $outH = 640;
        $e = self::ESCALA;
        $largura = $outW * $e;
        $altura = $outH * $e;

        $img = imagecreatetruecolor($largura, $altura);
        $branco = imagecolorallocate($img, 255, 255, 255);
        imagefilledrectangle($img, 0, 0, $largura - 1, $altura - 1, $branco);

        $ctx = [
            'img' => $img,
            'fonte' => self::letra(),
            'w' => $largura,
            'h' => $altura,
            'e' => $e,
            'branco' => $branco,
            'grelha' => imagecolorallocate($img, 225, 225, 225),
            'eixo' => imagecolorallocate($img, 140, 140, 140),
            'texto' => imagecolorallocate($img, 55, 55, 55),
            'cores' => array_map(
                fn (array $rgb): int => imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]),
                PaletaDosGraficos::rgb(),
            ),
        ];

        match ($dados['tipo']) {
            'barra' => $this->desenharBarras($ctx, $dados),
            'linha' => $this->desenharLinha($ctx, $dados),
            'queijo', 'donut' => $this->desenharQueijo($ctx, $dados, $dados['tipo'] === 'donut'),
            default => $this->desenharColunas($ctx, $dados),
        };

        if ($dados['legenda'] !== null) {
            $this->escrever($ctx, $dados['legenda'], 16 * $e, $altura - 14 * $e, self::LETRA_RODAPE * $e, $ctx['eixo']);
        }

        $saida = imagecreatetruecolor($outW, $outH);
        imagecopyresampled($saida, $img, 0, 0, 0, 0, $outW, $outH, $largura, $altura);

        ob_start();
        imagepng($saida, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * 5 marcas "redondas" a partir de 0; com negativos o eixo inclui o 0.
     *
     * @return list<float>
     */
    public static function marcasEixo(float $min, float $max): array
    {
        if ($min > 0) {
            $min = 0.0;
        }
        if ($max < 0) {
            $max = 0.0;
        }
        if ($min === $max) {
            $max = $min + 1;
        }

        $amplitude = $max - $min;
        $bruto = $amplitude / 4;
        $exp = (int) floor(log10(max($bruto, 0.0001)));
        $mag = 10 ** $exp;
        $norm = $bruto / $mag;
        $nice = $norm <= 1 ? 1.0 : ($norm <= 2 ? 2.0 : ($norm <= 5 ? 5.0 : 10.0));
        $passo = $nice * $mag;

        $inicio = floor($min / $passo) * $passo;
        $fim = ceil($max / $passo) * $passo;

        $marcas = [];
        for ($v = $inicio; $v <= $fim + ($passo / 2); $v += $passo) {
            $marcas[] = round($v, 10);
            if (count($marcas) >= 8) {
                break;
            }
        }

        if (! in_array(0.0, $marcas, true) && $inicio < 0 && $fim > 0) {
            $marcas[] = 0.0;
            sort($marcas);
        }

        return array_values($marcas);
    }

    public static function abreviar(float $n): string
    {
        $sinal = $n < 0 ? '-' : '';
        $abs = abs($n);

        if ($abs >= 1_000_000) {
            return $sinal.self::umaCasa($abs / 1_000_000).' M';
        }
        if ($abs >= 1000) {
            return $sinal.self::umaCasa($abs / 1000).' mil';
        }
        if (abs($abs - round($abs)) < 0.0001) {
            return $sinal.(string) (int) round($abs);
        }

        return $sinal.number_format($abs, 1, ',', '');
    }

    /**
     * @param  list<string>  $rotulos
     * @param  list<array{nome: string, valores: list<float>}>  $series
     * @return array{0: list<string>, 1: list<array{nome: string, valores: list<float>}>, 2: ?string}
     */
    private function reduzirQueijo(array $rotulos, array $series): array
    {
        $valores = $series[0]['valores'] ?? array_fill(0, count($rotulos), 0.0);
        $pares = [];
        $excluidas = 0;

        foreach ($rotulos as $i => $rotulo) {
            $valor = (float) ($valores[$i] ?? 0);
            if ($valor <= 0) {
                $excluidas++;

                continue;
            }
            $pares[] = ['i' => $i, 'rotulo' => $rotulo, 'valor' => $valor];
        }

        $legenda = $excluidas > 0 ? 'Excluídas fatias com valor 0 ou negativo.' : null;

        if (count($pares) > self::MAX_FATIAS) {
            $ordenados = $pares;
            usort($ordenados, fn (array $a, array $b): int => $b['valor'] <=> $a['valor']);
            $maiores = array_slice($ordenados, 0, self::MAX_FATIAS);
            $resto = array_slice($ordenados, self::MAX_FATIAS);
            usort($maiores, fn (array $a, array $b): int => $a['i'] <=> $b['i']);
            $pares = $maiores;
            $pares[] = [
                'i' => PHP_INT_MAX,
                'rotulo' => 'Outros',
                'valor' => array_sum(array_column($resto, 'valor')),
            ];
        }

        $novosRotulos = array_column($pares, 'rotulo');
        $novosValores = array_map(fn (array $p): float => (float) $p['valor'], $pares);
        $nome = $series[0]['nome'] ?? 'Valor';

        return [$novosRotulos, [['nome' => $nome, 'valores' => $novosValores]], $legenda];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{tipo: string, rotulos: list<string>, series: list<array{nome: string, valores: list<float>}>, legenda: ?string}  $dados
     */
    private function desenharColunas(array $ctx, array $dados): void
    {
        [$plot, $min, $max, $marcas] = $this->areaCartesiana($ctx, $dados, vertical: true);
        $n = count($dados['rotulos']);
        $seriesDeColunas = $dados['tipo'] === 'misto' ? array_slice($dados['series'], 0, 1) : $dados['series'];
        $nSeries = max(count($seriesDeColunas), 1);
        $grupo = $plot['w'] / max($n, 1);
        $barraLargura = $grupo * 0.7 / $nSeries;

        $this->grelhaEixoY($ctx, $plot, $min, $max, $marcas);

        foreach ($seriesDeColunas as $s => $serie) {
            $cor = $ctx['cores'][$s % count($ctx['cores'])];
            foreach ($serie['valores'] as $i => $valor) {
                $x0 = (int) round($plot['x'] + $i * $grupo + $grupo * 0.15 + $s * $barraLargura);
                $x1 = (int) round($x0 + $barraLargura);
                $y0 = $this->yDeValor($plot, $min, $max, 0.0);
                $y1 = $this->yDeValor($plot, $min, $max, $valor);
                imagefilledrectangle($ctx['img'], $x0, min($y0, $y1), max($x1, $x0 + 1), max($y0, $y1), $cor);
            }
        }

        $this->eixoZeroHorizontal($ctx, $plot, $min, $max);
        if ($dados['tipo'] === 'misto') {
            $this->desenharPontosDeLinha($ctx, $plot, $min, $max, $n, array_slice($dados['series'], 1, preserve_keys: true));
        }
        $this->rotulosCategoriaX($ctx, $plot, $dados['rotulos']);
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{tipo: string, rotulos: list<string>, series: list<array{nome: string, valores: list<float>}>, legenda: ?string}  $dados
     */
    private function desenharBarras(array $ctx, array $dados): void
    {
        [$plot, $min, $max, $marcas] = $this->areaCartesiana($ctx, $dados, vertical: false);
        $n = count($dados['rotulos']);
        $nSeries = max(count($dados['series']), 1);
        $grupo = $plot['h'] / max($n, 1);
        $barraAltura = $grupo * 0.7 / $nSeries;

        $this->grelhaEixoX($ctx, $plot, $min, $max, $marcas);

        foreach ($dados['series'] as $s => $serie) {
            $cor = $ctx['cores'][$s % count($ctx['cores'])];
            foreach ($serie['valores'] as $i => $valor) {
                $y0 = (int) round($plot['y'] + $i * $grupo + $grupo * 0.15 + $s * $barraAltura);
                $y1 = (int) round($y0 + $barraAltura);
                $x0 = $this->xDeValor($plot, $min, $max, 0.0);
                $x1 = $this->xDeValor($plot, $min, $max, $valor);
                imagefilledrectangle($ctx['img'], min($x0, $x1), $y0, max($x0, $x1), max($y1, $y0 + 1), $cor);
            }
        }

        $this->rotulosCategoriaY($ctx, $plot, $dados['rotulos']);
    }

    /**
     * Os pontos ficam ao centro de cada categoria, por cima do seu rótulo.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array{tipo: string, rotulos: list<string>, series: list<array{nome: string, valores: list<float>}>, legenda: ?string}  $dados
     */
    private function desenharLinha(array $ctx, array $dados): void
    {
        [$plot, $min, $max, $marcas] = $this->areaCartesiana($ctx, $dados, vertical: true);
        $n = max(count($dados['rotulos']), 1);

        $this->grelhaEixoY($ctx, $plot, $min, $max, $marcas);
        $this->eixoZeroHorizontal($ctx, $plot, $min, $max);

        $this->desenharPontosDeLinha($ctx, $plot, $min, $max, $n, $dados['series']);
        $this->rotulosCategoriaX($ctx, $plot, $dados['rotulos']);
    }

    private function desenharPontosDeLinha(array $ctx, array $plot, float $min, float $max, int $n, array $series): void
    {
        $e = $ctx['e'];
        foreach ($series as $s => $serie) {
            $cor = $ctx['cores'][$s % count($ctx['cores'])];
            $pontos = [];
            foreach ($serie['valores'] as $i => $valor) {
                $pontos[] = [
                    (int) round($plot['x'] + ($i + 0.5) * $plot['w'] / $n),
                    $this->yDeValor($plot, $min, $max, $valor),
                ];
            }

            imagesetthickness($ctx['img'], 3 * $e);
            for ($i = 1; $i < count($pontos); $i++) {
                imageline($ctx['img'], $pontos[$i - 1][0], $pontos[$i - 1][1], $pontos[$i][0], $pontos[$i][1], $cor);
            }
            imagesetthickness($ctx['img'], 1);

            $diametro = ($n > 30 ? 6 : 10) * $e;
            foreach ($pontos as [$x, $y]) {
                imagefilledellipse($ctx['img'], $x, $y, $diametro, $diametro, $cor);
                imagefilledellipse($ctx['img'], $x, $y, (int) ($diametro * 0.45), (int) ($diametro * 0.45), $ctx['branco']);
            }
        }

    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{tipo: string, rotulos: list<string>, series: list<array{nome: string, valores: list<float>}>, legenda: ?string}  $dados
     */
    private function desenharQueijo(array $ctx, array $dados, bool $donut): void
    {
        $e = $ctx['e'];
        $valores = $dados['series'][0]['valores'] ?? [];
        $total = array_sum($valores);
        if ($total <= 0) {
            return;
        }

        $rodape = $dados['legenda'] !== null ? 40 * $e : 0;
        $diam = (int) round(min($ctx['w'] * 0.52, ($ctx['h'] - $rodape) * 0.84));
        $tam = self::LETRA_LEGENDA * $e;

        // Queijo e legenda centrados como um grupo na largura da imagem.
        $larguraLegenda = max(array_map(
            fn (string $r): int => $this->larguraTexto($ctx, $this->cortarRotulo($r, self::ROTULO_LEGENDA_MAX).'   100,0 %', $tam),
            $dados['rotulos'],
        )) + (int) round($this->alturaLetra($ctx, $tam) * 1.1) + 14 * $e;
        $grupo = $diam + 48 * $e + $larguraLegenda;
        $cx = (int) round(max(24 * $e, ($ctx['w'] - $grupo) / 2) + $diam / 2);
        $cy = (int) round(($ctx['h'] - $rodape) / 2);

        $inicio = -90.0;
        foreach ($valores as $i => $valor) {
            $span = 360.0 * ($valor / $total);
            $fim = $inicio + $span;
            $cor = $ctx['cores'][$i % count($ctx['cores'])];
            if ($span >= 0.5) {
                imagefilledarc($ctx['img'], $cx, $cy, $diam, $diam, (int) round($inicio), (int) round($fim), $cor, IMG_ARC_PIE);
            }
            $inicio = $fim;
        }

        if ($donut) {
            $furo = (int) round($diam * 0.52);
            imagefilledellipse($ctx['img'], $cx, $cy, $furo, $furo, $ctx['branco']);
        }

        // Legenda centrada na vertical, à direita do queijo.
        $tam = self::LETRA_LEGENDA * $e;
        $alturaLetra = $this->alturaLetra($ctx, $tam);
        $caixa = (int) round($alturaLetra * 1.1);
        $linha = (int) round($alturaLetra * 1.9);
        $lx = $cx + (int) round($diam / 2) + 48 * $e;
        $ly = $cy - (int) round(count($dados['rotulos']) * $linha / 2);

        foreach ($dados['rotulos'] as $i => $rotulo) {
            $valor = (float) ($valores[$i] ?? 0);
            $pct = number_format(100 * $valor / $total, 1, ',', '').' %';
            $cor = $ctx['cores'][$i % count($ctx['cores'])];
            imagefilledrectangle($ctx['img'], $lx, $ly, $lx + $caixa, $ly + $caixa, $cor);
            $this->escrever($ctx, $this->cortarRotulo($rotulo, self::ROTULO_LEGENDA_MAX).'   '.$pct, $lx + $caixa + 14 * $e, $ly + $caixa - (int) round($caixa * 0.12), $tam, $ctx['texto']);
            $ly += $linha;
        }
    }

    /**
     * Área do gráfico com margens medidas pelo texto que vai à volta.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array{tipo: string, rotulos: list<string>, series: list<array{nome: string, valores: list<float>}>, legenda: ?string}  $dados
     * @return array{0: array{x: int, y: int, w: int, h: int, inclinar: bool}, 1: float, 2: float, 3: list<float>}
     */
    private function areaCartesiana(array $ctx, array $dados, bool $vertical): array
    {
        $e = $ctx['e'];
        $todos = array_merge(...array_map(fn (array $s): array => $s['valores'], $dados['series']));
        $marcas = self::marcasEixo(min($todos), max($todos));
        $min = min($marcas);
        $max = max($marcas);

        $letraEixo = self::LETRA_EIXO * $e;
        $alturaEixo = $this->alturaLetra($ctx, $letraEixo);
        $larguraMarcas = max(array_map(fn (float $m): int => $this->larguraTexto($ctx, self::abreviar($m), $letraEixo), $marcas));
        $rodape = $dados['legenda'] !== null ? $this->alturaLetra($ctx, self::LETRA_RODAPE * $e) + 16 * $e : 0;

        $topo = 14 * $e + (int) ($alturaEixo / 2) + $this->legendaDeSeries($ctx, $dados['series']);
        $direita = 28 * $e;
        $inclinar = false;

        if ($vertical) {
            $esquerda = $larguraMarcas + 18 * $e;
            $larguraUtil = $ctx['w'] - $esquerda - $direita;
            $inclinar = $this->inclinarRotulos($ctx, $dados['rotulos'], $larguraUtil);
            $fundo = $this->alturaRotulosX($ctx, $dados['rotulos'], $inclinar) + 20 * $e + $rodape;
        } else {
            $larguraRotulos = max(array_map(
                fn (string $r): int => $this->larguraTexto($ctx, $this->cortarRotulo($r), self::LETRA_CATEGORIA * $e),
                $dados['rotulos'],
            ));
            $esquerda = min($larguraRotulos + 20 * $e, (int) ($ctx['w'] * 0.4));
            $fundo = $alturaEixo + 26 * $e + $rodape;
            // Os valores do eixo ficam centrados na marca: o da ponta direita
            // precisa de meia largura livre, senão sai cortado ("100 m").
            $direita = max($direita, (int) ($larguraMarcas / 2) + 12 * $e);
        }

        $plot = [
            'x' => $esquerda,
            'y' => $topo,
            'w' => (int) ($ctx['w'] - $esquerda - $direita),
            'h' => (int) ($ctx['h'] - $topo - $fundo),
            'inclinar' => $inclinar,
        ];

        return [$plot, $min, $max, $marcas];
    }

    /**
     * Com mais de uma série (linhas por série, misto), desenha a legenda por
     * cima do gráfico, centrada, e quebra a fila quando não cabe: no papel as
     * cores sozinhas não dizem qual é a série. Devolve a altura que ocupou.
     *
     * @param  array<string, mixed>  $ctx
     * @param  list<array{nome: string, valores: list<float>}>  $series
     */
    private function legendaDeSeries(array $ctx, array $series): int
    {
        if (count($series) < 2) {
            return 0;
        }

        $e = $ctx['e'];
        $tam = self::LETRA_LEGENDA * $e;
        $alturaLetra = $this->alturaLetra($ctx, $tam);
        $caixa = (int) round($alturaLetra * 1.1);
        $folga = 14 * $e;
        $entre = 40 * $e;
        $linha = (int) round($alturaLetra * 1.9);
        $util = $ctx['w'] - 48 * $e;

        /** @var list<list<array{0: int, 1: string, 2: int}>> $filas */
        $filas = [[]];
        $larguras = [0];
        foreach ($series as $s => $serie) {
            $nome = $this->cortarRotulo($serie['nome'], self::ROTULO_LEGENDA_MAX);
            $largura = $caixa + $folga + $this->larguraTexto($ctx, $nome, $tam);
            $f = count($filas) - 1;
            $ocupada = $filas[$f] === [] ? $largura : $larguras[$f] + $entre + $largura;

            if ($filas[$f] !== [] && $ocupada > $util) {
                $filas[] = [];
                $larguras[] = 0;
                $f++;
                $ocupada = $largura;
            }

            $filas[$f][] = [$s, $nome, $largura];
            $larguras[$f] = $ocupada;
        }

        $y = 14 * $e;
        foreach ($filas as $f => $itens) {
            $x = (int) round(($ctx['w'] - $larguras[$f]) / 2);
            foreach ($itens as [$s, $nome, $largura]) {
                $cor = $ctx['cores'][$s % count($ctx['cores'])];
                imagefilledrectangle($ctx['img'], $x, $y, $x + $caixa, $y + $caixa, $cor);
                $this->escrever($ctx, $nome, $x + $caixa + $folga, $y + $caixa - (int) round($caixa * 0.12), $tam, $ctx['texto']);
                $x += $largura + $entre;
            }
            $y += $linha;
        }

        return count($filas) * $linha + 6 * $e;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  list<string>  $rotulos
     */
    private function inclinarRotulos(array $ctx, array $rotulos, int $larguraUtil): bool
    {
        $n = count($rotulos);
        if ($n > 12) {
            return true;
        }

        $espaco = $larguraUtil / max($n, 1);
        $maior = max(array_map(fn (string $r): int => $this->larguraTexto($ctx, $this->cortarRotulo($r), self::LETRA_CATEGORIA * $ctx['e']), $rotulos));

        return $maior > $espaco * 0.92;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  list<string>  $rotulos
     */
    private function alturaRotulosX(array $ctx, array $rotulos, bool $inclinar): int
    {
        if (! $inclinar) {
            return $this->alturaLetra($ctx, self::LETRA_CATEGORIA * $ctx['e']);
        }

        $tam = self::LETRA_CATEGORIA_INCLINADA * $ctx['e'];
        $maior = 0;
        foreach ($rotulos as $rotulo) {
            $box = imagettfbbox($tam, 45, $ctx['fonte'], $this->cortarRotulo($rotulo));
            if ($box !== false) {
                $ys = [$box[1], $box[3], $box[5], $box[7]];
                $maior = max($maior, max($ys) - min($ys));
            }
        }

        return $maior;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{x: int, y: int, w: int, h: int, inclinar: bool}  $plot
     * @param  list<float>  $marcas
     */
    private function grelhaEixoY(array $ctx, array $plot, float $min, float $max, array $marcas): void
    {
        $e = $ctx['e'];
        $tam = self::LETRA_EIXO * $e;
        $meiaLetra = (int) round($this->alturaLetra($ctx, $tam) / 2);

        imagesetthickness($ctx['img'], $e);
        foreach ($marcas as $marca) {
            $y = $this->yDeValor($plot, $min, $max, $marca);
            imageline($ctx['img'], $plot['x'], $y, $plot['x'] + $plot['w'], $y, $ctx['grelha']);
            $this->escrever($ctx, self::abreviar($marca), $plot['x'] - 12 * $e, $y + $meiaLetra, $tam, $ctx['eixo'], direita: true);
        }
        imagesetthickness($ctx['img'], 1);
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{x: int, y: int, w: int, h: int, inclinar: bool}  $plot
     */
    private function eixoZeroHorizontal(array $ctx, array $plot, float $min, float $max): void
    {
        $y0 = $this->yDeValor($plot, $min, $max, 0.0);
        imagesetthickness($ctx['img'], $ctx['e'] + 1);
        imageline($ctx['img'], $plot['x'], $y0, $plot['x'] + $plot['w'], $y0, $ctx['eixo']);
        imagesetthickness($ctx['img'], 1);
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{x: int, y: int, w: int, h: int, inclinar: bool}  $plot
     * @param  list<float>  $marcas
     */
    private function grelhaEixoX(array $ctx, array $plot, float $min, float $max, array $marcas): void
    {
        $e = $ctx['e'];
        $tam = self::LETRA_EIXO * $e;
        $yTexto = $plot['y'] + $plot['h'] + 14 * $e + $this->alturaLetra($ctx, $tam);

        imagesetthickness($ctx['img'], $e);
        foreach ($marcas as $marca) {
            $x = $this->xDeValor($plot, $min, $max, $marca);
            imageline($ctx['img'], $x, $plot['y'], $x, $plot['y'] + $plot['h'], $ctx['grelha']);
            $this->escrever($ctx, self::abreviar($marca), $x, $yTexto, $tam, $ctx['eixo'], centro: true);
        }

        $x0 = $this->xDeValor($plot, $min, $max, 0.0);
        imagesetthickness($ctx['img'], $e + 1);
        imageline($ctx['img'], $x0, $plot['y'], $x0, $plot['y'] + $plot['h'], $ctx['eixo']);
        imagesetthickness($ctx['img'], 1);
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{x: int, y: int, w: int, h: int, inclinar: bool}  $plot
     * @param  list<string>  $rotulos
     */
    private function rotulosCategoriaX(array $ctx, array $plot, array $rotulos): void
    {
        $n = max(count($rotulos), 1);
        $e = $ctx['e'];
        $passo = (int) ceil($n / self::MAX_ROTULOS_VISIVEIS);
        $yEixo = $plot['y'] + $plot['h'];

        foreach ($rotulos as $i => $rotulo) {
            if ($i % $passo !== 0) {
                continue;
            }

            $x = (int) round($plot['x'] + ($i + 0.5) * $plot['w'] / $n);

            if ($plot['inclinar']) {
                $this->escreverInclinado($ctx, $this->cortarRotulo($rotulo), $x, $yEixo + 12 * $e, self::LETRA_CATEGORIA_INCLINADA * $e, $ctx['eixo']);
            } else {
                $tam = self::LETRA_CATEGORIA * $e;
                $this->escrever($ctx, $this->cortarRotulo($rotulo), $x, $yEixo + 12 * $e + $this->alturaLetra($ctx, $tam), $tam, $ctx['eixo'], centro: true);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{x: int, y: int, w: int, h: int, inclinar: bool}  $plot
     * @param  list<string>  $rotulos
     */
    private function rotulosCategoriaY(array $ctx, array $plot, array $rotulos): void
    {
        $n = max(count($rotulos), 1);
        $e = $ctx['e'];
        $tam = self::LETRA_CATEGORIA * $e;
        $meiaLetra = (int) round($this->alturaLetra($ctx, $tam) / 2);
        $passo = (int) ceil($n / self::MAX_ROTULOS_VISIVEIS);

        foreach ($rotulos as $i => $rotulo) {
            if ($i % $passo !== 0) {
                continue;
            }

            $y = (int) round($plot['y'] + ($i + 0.5) * $plot['h'] / $n) + $meiaLetra;
            $this->escrever($ctx, $this->cortarRotulo($rotulo), $plot['x'] - 12 * $e, $y, $tam, $ctx['eixo'], direita: true);
        }
    }

    /**
     * @param  array{x: int, y: int, w: int, h: int, inclinar: bool}  $plot
     */
    private function yDeValor(array $plot, float $min, float $max, float $valor): int
    {
        $t = ($valor - $min) / max($max - $min, 0.0001);

        return (int) round($plot['y'] + $plot['h'] * (1 - $t));
    }

    /**
     * @param  array{x: int, y: int, w: int, h: int, inclinar: bool}  $plot
     */
    private function xDeValor(array $plot, float $min, float $max, float $valor): int
    {
        $t = ($valor - $min) / max($max - $min, 0.0001);

        return (int) round($plot['x'] + $plot['w'] * $t);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function escrever(array $ctx, string $texto, int $x, int $y, int $tamanho, int $cor, bool $direita = false, bool $centro = false): void
    {
        $largura = $this->larguraTexto($ctx, $texto, $tamanho);

        if ($direita) {
            $x -= $largura;
        } elseif ($centro) {
            $x -= (int) round($largura / 2);
        }

        imagettftext($ctx['img'], $tamanho, 0, $x, $y, $cor, $ctx['fonte'], $texto);
    }

    /**
     * Texto a 45° que acaba debaixo da marca e desce para a esquerda.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function escreverInclinado(array $ctx, string $texto, int $x, int $y, int $tamanho, int $cor): void
    {
        $box = imagettfbbox($tamanho, 45, $ctx['fonte'], $texto);
        if ($box === false) {
            return;
        }

        // (box[4], box[5]) é o canto superior direito do texto rodado.
        imagettftext($ctx['img'], $tamanho, 45, $x - $box[4], $y - $box[5], $cor, $ctx['fonte'], $texto);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function larguraTexto(array $ctx, string $texto, int $tamanho): int
    {
        $box = imagettfbbox($tamanho, 0, $ctx['fonte'], $texto);

        return $box === false ? 0 : abs($box[2] - $box[0]);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function alturaLetra(array $ctx, int $tamanho): int
    {
        $box = imagettfbbox($tamanho, 0, $ctx['fonte'], 'Ág');

        return $box === false ? $tamanho : abs($box[1] - $box[7]);
    }

    /**
     * @param  list<array{nome: string, valores: list<float>}>  $series
     */
    private function todosZero(array $series): bool
    {
        if ($series === []) {
            return true;
        }

        foreach ($series as $serie) {
            foreach ($serie['valores'] as $valor) {
                if ($valor != 0.0) {
                    return false;
                }
            }
        }

        return true;
    }

    private function cortarRotulo(string $rotulo, int $maximo = self::ROTULO_MAX): string
    {
        if (mb_strlen($rotulo) <= $maximo) {
            return $rotulo;
        }

        return mb_substr($rotulo, 0, $maximo - 1).'…';
    }

    private function sanitizar(string $texto): string
    {
        return (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $texto);
    }

    private function assertarFonte(): void
    {
        $info = gd_info();
        if (! ($info['FreeType Support'] ?? false)) {
            throw new RuntimeException('GD sem suporte FreeType.');
        }

        $fonte = self::letra();
        if ($fonte === '' || ! is_file($fonte)) {
            throw new RuntimeException('Fonte do gráfico não encontrada.');
        }
    }

    private static function umaCasa(float $n): string
    {
        $txt = number_format($n, 1, ',', '');

        return str_ends_with($txt, ',0') ? mb_substr($txt, 0, -2) : $txt;
    }

    /**
     * A letra dos graficos: a da configuracao ou, sem ela, a DejaVu Sans que
     * vem com o dompdf (tem os acentos todos).
     */
    public static function letra(): string
    {
        $configurada = (string) config('reports.letra_dos_graficos');

        if ($configurada !== '') {
            return $configurada;
        }

        $dompdf = dirname((string) (new \ReflectionClass(Dompdf::class))->getFileName(), 2);

        return $dompdf.'/lib/fonts/DejaVuSans.ttf';
    }
}
