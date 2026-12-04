<?php

declare(strict_types=1);

namespace Filament\Reports\Servicos;

use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Reports\Enums\TipoBlocoRelatorio;
use Filament\Reports\Ligadores\CabecalhoDosDocumentos;
use Filament\Reports\Ligadores\Ficheiros;
use Filament\Reports\Models\BlocoDeRelatorio;
use Filament\Reports\Models\CorridaDeRelatorio;
use Filament\Reports\Models\Relatorio;
use Filament\Reports\Motor\ResolucaoDePeriodos;
use Filament\Reports\Servicos\DTO\BlocoDesenhavel;
use Filament\Reports\Servicos\Exportacao\LivroDeRelatorio;
use Filament\Reports\Servicos\Graficos\ImagemDoGrafico;
use Filament\Reports\Tempo;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as FormatoExcel;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * O PDF e o Excel de um relatorio inteiro: traduz cada bloco num conjunto de
 * colunas e linhas pelo MESMO desenhador que a pagina usa, nunca uma segunda
 * leitura da base, e entrega esse conjunto aos dois formatos por igual.
 *
 * O grafico vai em PNG desenhado no servidor para o PDF, porque o dompdf nao
 * corre JavaScript, e nativo no Excel, ligado as celulas da folha do bloco.
 *
 * Quando o relatorio pergunta o periodo ao executar, o intervalo nunca esta
 * gravado: vem nas opcoes da corrida e e injectado bloco a bloco.
 */
final class ServicoDeExportacao
{
    /**
     * O tecto da exportacao: nao e paginacao, e a unica rede contra um
     * relatorio com dezenas de milhares de linhas. E maior do que o da
     * pagina, que aqui e suposto trazer tudo e nao uma amostra.
     */
    public const LIMITE_DE_LINHAS = 20000;

    /**
     * O tecto de linhas de cada tabela no PDF. O dompdf gasta perto de meio
     * megabyte por linha de uma tabela larga: com mil linhas passa de 1 GB e a
     * exportacao morre. O PDF leva as primeiras linhas e diz quantas sao no
     * total; o Excel leva todas. Muda-se em reports.linhas_no_pdf.
     */
    public const LIMITE_DO_PDF = 250;

    public function __construct(
        private readonly DesenhadorDeBlocos $desenhador,
        private readonly ImagemDoGrafico $graficos,
        private readonly Ficheiros $armazenamento,
    ) {}

    /** @return string o caminho do ficheiro na pasta da escola */
    public function paraExcel(Relatorio $relatorio, CorridaDeRelatorio $corrida): string
    {
        $blocos = $this->blocos($relatorio, $corrida);

        $caminho = $this->armazenamento->caminho(self::nomeDoFicheiro($corrida, 'xlsx'));

        // Pelo disco do ligador Ficheiros, o mesmo do PDF (nao o disco por omissao).
        $this->armazenamento->disco()->put($caminho, Excel::raw(new LivroDeRelatorio($relatorio, $blocos), FormatoExcel::XLSX));

        return $caminho;
    }

    /** @return string o caminho do ficheiro na pasta da escola */
    public function paraPdf(Relatorio $relatorio, CorridaDeRelatorio $corrida): string
    {
        $empresa = (string) ($relatorio->tenant_id ?? $corrida->tenant_id);
        $cabecalho = app(CabecalhoDosDocumentos::class);
        // Uma linha a mais do que o tecto: chega para saber que a tabela foi cortada
        // sem desenhar as milhares que o PDF nao vai mostrar.
        $blocos = $this->comImagensDosGraficos(
            $this->cortadosParaOPdf($this->blocos($relatorio, $corrida, self::limiteDoPdf() + 1)),
            $relatorio,
        );

        $pdf = Pdf::loadView('reports::pdf.relatorio', [
            'empresa' => [
                'nome' => $cabecalho->nome($empresa),
                'subtitulo' => $cabecalho->subtitulo($empresa),
                'logotipo' => $cabecalho->logotipoParaPdf(),
            ],
            'relatorio' => [
                'nome' => $relatorio->nome,
                'descricao' => $relatorio->descricao,
                'tipo' => $relatorio->tipo->getLabel(),
                // Relatórios semeados não têm autor: o cabeçalho omite a linha.
                'autor' => $relatorio->autor?->name,
                'gerado_em' => Tempo::agora()->format('d/m/Y H:i'),
            ],
            'blocos' => $blocos,
        ])
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => true,
                'defaultFont' => 'sans-serif',
            ]);

        $caminho = $this->armazenamento->caminho(self::nomeDoFicheiro($corrida, 'pdf'));
        $this->armazenamento->disco()->put($caminho, $pdf->output());

        return $caminho;
    }

    public static function limiteDoPdf(): int
    {
        return max(1, (int) config('reports.linhas_no_pdf', self::LIMITE_DO_PDF));
    }

    /**
     * As tabelas compridas ficam com as primeiras linhas e levam a marca
     * `cortado`, para o PDF avisar que a lista completa esta no Excel.
     *
     * @param  list<array<string, mixed>>  $blocos
     * @return list<array<string, mixed>>
     */
    private function cortadosParaOPdf(array $blocos): array
    {
        $tecto = self::limiteDoPdf();

        return array_map(function (array $bloco) use ($tecto): array {
            if (($bloco['tipo'] ?? null) !== TipoBlocoRelatorio::Tabela->value || count($bloco['rows'] ?? []) <= $tecto) {
                return $bloco;
            }

            $bloco['rows'] = array_slice($bloco['rows'], 0, $tecto);
            $bloco['cortado'] = true;

            return $bloco;
        }, $blocos);
    }

    /**
     * Os blocos em colunas e linhas, com o limite de linhas por bloco. Um
     * bloco de dados leva a marca `truncado` quando bateu no tecto.
     *
     * @return list<array<string, mixed>>
     */
    public function blocos(Relatorio $relatorio, CorridaDeRelatorio $corrida, ?int $limite = null, bool $comGrafico = true): array
    {
        $limite ??= self::LIMITE_DE_LINHAS;

        $relatorio->loadMissing(['blocos', 'autor']);

        $opcoes = (array) ($corrida->opcoes ?? []);

        return $relatorio->blocos
            ->sortBy('ordem')
            ->values()
            ->map(function (BlocoDeRelatorio $bloco) use ($relatorio, $opcoes, $limite, $comGrafico): array {
                if ($bloco->tipo === TipoBlocoRelatorio::Texto) {
                    return [
                        'titulo' => $bloco->titulo ?? 'Texto',
                        'tipo' => TipoBlocoRelatorio::Texto->value,
                        'texto' => (string) ($bloco->config['corpo'] ?? 'sem dados'),
                    ];
                }

                $desenhavel = $this->desenhavelDe($bloco, $relatorio, $opcoes, $limite);

                $payload = match ($bloco->tipo) {
                    TipoBlocoRelatorio::Tabela => $this->blocoDeTabela($bloco, $desenhavel),
                    TipoBlocoRelatorio::Numero => $this->blocoDeNumero($bloco, $desenhavel),
                    default => $this->blocoDeGrafico($bloco, $desenhavel, $comGrafico),
                };

                $payload['truncado'] = count($payload['rows'] ?? []) >= $limite;

                return $payload;
            })
            ->all();
    }

    /**
     * Desenha o PNG de cada bloco de grafico. A imagem so existe neste
     * caminho do PDF.
     *
     * @param  list<array<string, mixed>>  $blocos
     * @return list<array<string, mixed>>
     */
    private function comImagensDosGraficos(array $blocos, Relatorio $relatorio): array
    {
        foreach ($blocos as $i => $bloco) {
            if (($bloco['tipo'] ?? null) !== TipoBlocoRelatorio::Grafico->value || ! isset($bloco['grafico'])) {
                continue;
            }

            try {
                $png = $this->graficos->png($bloco['grafico']);
            } catch (Throwable $e) {
                Log::warning('relatorio.grafico_falhou', [
                    'relatorio_id' => $relatorio->getKey(),
                    'bloco' => $bloco['titulo'] ?? null,
                    'erro' => $e->getMessage(),
                ]);

                continue;
            }

            if ($png === null) {
                $blocos[$i]['sem_dados'] = true;
                $blocos[$i]['nota'] = 'Sem dados no período.';

                continue;
            }

            $blocos[$i]['imagem'] = 'data:image/png;base64,'.base64_encode($png);
            $blocos[$i]['nota'] = 'Valores do gráfico';
        }

        return $blocos;
    }

    /** @param  array<string, mixed>  $opcoes */
    private function desenhavelDe(BlocoDeRelatorio $bloco, Relatorio $relatorio, array $opcoes, int $limite): BlocoDesenhavel
    {
        $periodo = $relatorio->datas['periodo'] ?? null;

        if ($periodo !== ResolucaoDePeriodos::PERGUNTAR) {
            return BlocoDesenhavel::doModelo($bloco, $limite);
        }

        $datas = (array) ($relatorio->datas ?? []);
        $datas['de'] = $opcoes['de'] ?? null;
        $datas['ate'] = $opcoes['ate'] ?? null;

        return BlocoDesenhavel::deConfiguracao($bloco->tenant_id, [
            'dominio' => $bloco->dominio,
            'tipo' => $bloco->tipo->value,
            'titulo' => $bloco->titulo,
            'config' => $bloco->config ?? [],
            'filtros' => $bloco->filtros ?? [],
            'filtros_relatorio' => $relatorio->filtros ?? [],
            'datas' => $datas,
            'limite' => $limite,
        ]);
    }

    /** @return array<string, mixed> */
    private function blocoDeTabela(BlocoDeRelatorio $bloco, BlocoDesenhavel $desenhavel): array
    {
        $tabela = $this->desenhador->tabela($desenhavel);

        return [
            'titulo' => $tabela['heading'] ?? $bloco->titulo ?? 'Tabela',
            'tipo' => TipoBlocoRelatorio::Tabela->value,
            'columns' => $tabela['columns'],
            'rows' => $tabela['rows'],
        ];
    }

    /** @return array<string, mixed> */
    private function blocoDeNumero(BlocoDeRelatorio $bloco, BlocoDesenhavel $desenhavel): array
    {
        $numero = $this->desenhador->numero($desenhavel);

        return [
            'titulo' => $numero['label'] ?? $bloco->titulo ?? 'Indicador',
            'tipo' => TipoBlocoRelatorio::Numero->value,
            'columns' => ['indicador' => 'Indicador', 'valor' => 'Valor'],
            'rows' => [['indicador' => $numero['label'], 'valor' => $numero['value']]],
        ];
    }

    /** @return array<string, mixed> */
    private function blocoDeGrafico(BlocoDeRelatorio $bloco, BlocoDesenhavel $desenhavel, bool $comGrafico): array
    {
        $grafico = $this->desenhador->grafico($desenhavel);
        $rotulos = $grafico['data']['labels'] ?? [];
        $series = $grafico['data']['datasets'] ?? [];

        $colunas = ['categoria' => 'Categoria'];

        foreach ($series as $i => $serie) {
            $colunas['serie_'.$i] = (string) ($serie['label'] ?? 'Valor');
        }

        $linhas = [];

        foreach ($rotulos as $indice => $rotulo) {
            $linha = ['categoria' => $rotulo];

            foreach ($series as $i => $serie) {
                $linha['serie_'.$i] = $serie['data'][$indice] ?? null;
            }

            $linhas[] = $linha;
        }

        $payload = [
            'titulo' => $grafico['heading'] ?? $bloco->titulo ?? 'Gráfico',
            'tipo' => TipoBlocoRelatorio::Grafico->value,
            'columns' => $colunas,
            'rows' => $linhas,
            'nota' => '(dados do gráfico)',
        ];

        if ($comGrafico) {
            $payload['grafico'] = $this->graficoDe($bloco, $rotulos, $series);
        }

        return $payload;
    }

    /**
     * @param  list<string>  $rotulos
     * @param  list<array<string, mixed>>  $series
     * @return array{tipo: string, rotulos: list<string>, series: list<array{nome: string, valores: list<float>}>}
     */
    private function graficoDe(BlocoDeRelatorio $bloco, array $rotulos, array $series): array
    {
        $feitios = ['coluna', 'barra', 'linha', 'queijo', 'donut', 'misto'];
        $feitio = (string) ($bloco->config['feitio'] ?? 'coluna');

        if (! in_array($feitio, $feitios, true)) {
            $feitio = 'coluna';
        }

        $saida = [];

        foreach ($series as $serie) {
            $valores = [];

            foreach ($rotulos as $indice => $_) {
                $valor = $serie['data'][$indice] ?? null;
                $valores[] = $valor === null ? 0.0 : (float) $valor;
            }

            $saida[] = [
                'nome' => (string) ($serie['label'] ?? 'Valor'),
                'valores' => $valores,
            ];
        }

        return [
            'tipo' => $feitio,
            'rotulos' => array_values($rotulos),
            'series' => $saida,
        ];
    }

    private static function nomeDoFicheiro(CorridaDeRelatorio $corrida, string $extensao): string
    {
        return "relatorios/corridas/{$corrida->getKey()}.{$extensao}";
    }
}
