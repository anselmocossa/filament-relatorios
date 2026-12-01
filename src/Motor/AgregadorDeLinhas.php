<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Filament\Relatorios\Ligadores\RegraDeAprovacao;
use Filament\Relatorios\Motor\DTO\EscolhaDeMetrica;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Motor\Excepcoes\ConsultaInvalida;

/**
 * Agrupa linhas ja calculadas (Notas) pelas colunas que a pessoa marcou.
 * As contas que nao cabem num GROUP BY (media dos alunos, aprovacao,
 * percentagem, lista de nomes) fazem-se aqui.
 */
final class AgregadorDeLinhas
{
    /**
     * @param  list<array<string, mixed>>  $linhas
     * @param  list<string>  $grupos
     * @param  list<EscolhaDeMetrica>  $escolhas
     * @param  list<string>  $listas  dimensoes cujos nomes se juntam na celula
     * @param  array<string, mixed>  $restringir
     * @param  array<string, MetricaDeRelatorio>  $declaradas
     * @return list<array<string, mixed>>
     */
    public function agregar(array $linhas, array $grupos, array $escolhas, array $listas, array $restringir, array $declaradas): array
    {
        foreach ($escolhas as $escolha) {
            $metrica = $declaradas[$escolha->metrica] ?? null;

            if ($metrica === null) {
                throw ConsultaInvalida::metricaDesconhecida($escolha->metrica);
            }

            if (! $metrica->permite($escolha->agregacao)) {
                throw ConsultaInvalida::contaNaoPermitida($escolha->metrica, $escolha->agregacao);
            }
        }

        $linhas = $this->restringir($linhas, $restringir);
        $baldes = [];

        foreach ($linhas as $linha) {
            $partes = [];

            foreach ($grupos as $grupo) {
                $partes[] = (string) ($linha[$grupo] ?? '');
            }

            $baldes[implode("\x1f", $partes)][] = $linha;
        }

        $saida = [];

        foreach ($baldes as $balde) {
            $amostra = $balde[0];
            $linha = [];

            foreach ($grupos as $grupo) {
                $valor = trim((string) ($amostra[$grupo] ?? ''));
                $linha[$grupo] = $valor !== '' ? $valor : 'sem dados';
            }

            foreach ($listas as $lista) {
                if (in_array($lista, $grupos, true)) {
                    continue;
                }

                $linha[$lista] = $this->juntarNomes($balde, $lista);
            }

            foreach ($escolhas as $escolha) {
                $metrica = $declaradas[$escolha->metrica];
                $linha[$escolha->chaveDeSaida()] = $this->conta($escolha->agregacao, $metrica, $balde);
            }

            $saida[] = $linha;
        }

        return $saida;
    }

    /**
     * @param  list<array<string, mixed>>  $linhas
     * @param  array<string, mixed>  $restringir
     * @return list<array<string, mixed>>
     */
    private function restringir(array $linhas, array $restringir): array
    {
        foreach ($restringir as $chave => $valor) {
            if (! is_string($chave) || ! filled($valor)) {
                continue;
            }

            $esperado = (string) $valor;
            $linhas = array_values(array_filter(
                $linhas,
                fn (array $linha): bool => (string) ($linha[$chave] ?? '') === $esperado,
            ));
        }

        return $linhas;
    }

    /**
     * @param  list<array<string, mixed>>  $balde
     */
    private function juntarNomes(array $balde, string $coluna): string
    {
        $nomes = [];

        foreach ($balde as $linha) {
            $nome = trim((string) ($linha[$coluna] ?? ''));

            if ($nome !== '' && $nome !== 'sem dados') {
                $nomes[$nome] = $nome;
            }
        }

        natcasesort($nomes);

        return $nomes === [] ? 'sem dados' : implode(', ', $nomes);
    }

    /**
     * @param  list<array<string, mixed>>  $balde
     */
    private function conta(string $agregacao, MetricaDeRelatorio $metrica, array $balde): int|float|null
    {
        return match ($agregacao) {
            MetricaDeRelatorio::SOMA => $this->soma($this->numeros($balde, $metrica->coluna)),
            MetricaDeRelatorio::MEDIA => $this->media($this->numeros($balde, $metrica->coluna)),
            MetricaDeRelatorio::MINIMO => $this->numeros($balde, $metrica->coluna) === [] ? null : min($this->numeros($balde, $metrica->coluna)),
            MetricaDeRelatorio::MAXIMO => $this->numeros($balde, $metrica->coluna) === [] ? null : max($this->numeros($balde, $metrica->coluna)),
            MetricaDeRelatorio::CONTAR => $metrica->coluna === '*' ? count($balde) : count(array_filter(
                $balde,
                fn (array $linha): bool => filled($linha[$metrica->coluna] ?? null),
            )),
            MetricaDeRelatorio::CONTAR_DISTINTOS => $this->distintos($balde, $metrica->coluna),
            MetricaDeRelatorio::PERCENTAGEM => $this->percentagem($this->numeros($balde, $metrica->coluna), (int) $metrica->limiar),
            MetricaDeRelatorio::MEDIA_DOS_ALUNOS => $this->mediaDosAlunos($balde),
            MetricaDeRelatorio::APROVACAO => $this->aprovacao($balde),
            default => throw ConsultaInvalida::contaDesconhecida($agregacao),
        };
    }

    /**
     * @param  list<array<string, mixed>>  $balde
     * @return list<float>
     */
    private function numeros(array $balde, string $coluna): array
    {
        $numeros = [];

        foreach ($balde as $linha) {
            $valor = $linha[$coluna] ?? null;

            if (is_numeric($valor)) {
                $numeros[] = (float) $valor;
            }
        }

        return $numeros;
    }

    /** @param  list<float>  $numeros */
    private function soma(array $numeros): ?float
    {
        return $numeros === [] ? null : array_sum($numeros);
    }

    /** @param  list<float>  $numeros */
    private function media(array $numeros): ?float
    {
        return $numeros === [] ? null : round(array_sum($numeros) / count($numeros), 2);
    }

    /** @param  list<float>  $numeros */
    private function percentagem(array $numeros, int $limiar): ?float
    {
        if ($numeros === []) {
            return null;
        }

        $parte = count(array_filter($numeros, fn (float $numero): bool => $numero >= $limiar));

        return round($parte / count($numeros) * 100, 2);
    }

    /**
     * @param  list<array<string, mixed>>  $balde
     */
    private function distintos(array $balde, string $coluna): int
    {
        $vistos = [];

        foreach ($balde as $linha) {
            $valor = trim((string) ($linha[$coluna] ?? ''));

            if ($valor !== '') {
                $vistos[$valor] = true;
            }
        }

        return count($vistos);
    }

    /**
     * @param  list<array<string, mixed>>  $balde
     * @return array<string, list<int|null>>
     */
    private function porAluno(array $balde): array
    {
        $porAluno = [];

        foreach ($balde as $linha) {
            $aluno = (string) ($linha['aluno_id'] ?? '');

            if ($aluno === '') {
                continue;
            }

            $nota = $linha['nota_final'] ?? null;
            $porAluno[$aluno][] = is_numeric($nota) ? (int) $nota : null;
        }

        return $porAluno;
    }

    /**
     * @param  list<array<string, mixed>>  $balde
     */
    private function mediaDosAlunos(array $balde): ?float
    {
        $medias = [];

        foreach ($this->porAluno($balde) as $notas) {
            $numericas = array_values(array_filter($notas, fn (?int $nota): bool => $nota !== null));

            if ($numericas !== []) {
                $medias[] = array_sum($numericas) / count($numericas);
            }
        }

        return $this->media($medias);
    }

    /**
     * @param  list<array<string, mixed>>  $balde
     */
    private function aprovacao(array $balde): ?float
    {
        $aprovados = 0;
        $comNotas = 0;

        foreach ($this->porAluno($balde) as $notas) {
            if ($notas === [] || in_array(null, $notas, true)) {
                continue;
            }

            $comNotas++;
            if (app(RegraDeAprovacao::class)->aprovado($notas)) {
                $aprovados++;
            }
        }

        if ($comNotas === 0) {
            return null;
        }

        return round($aprovados / $comNotas * 100, 2);
    }
}
