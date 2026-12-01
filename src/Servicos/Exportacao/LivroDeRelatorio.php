<?php

declare(strict_types=1);

namespace Filament\Relatorios\Servicos\Exportacao;

use Filament\Relatorios\Enums\TipoBlocoRelatorio;
use Filament\Relatorios\Models\Relatorio;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * O Excel completo de um relatorio: a folha "Resumo", a folha "Gráficos" e
 * uma folha por bloco com dados. Os blocos de texto nao tem folha propria,
 * que ja aparecem descritos no resumo.
 *
 * Implementa Export de proposito: o Excel::store() recusa uma classe que nao
 * o declare, mesmo tendo as folhas todas. Foi o mesmo tropecao da troca de
 * dados.
 */
final class LivroDeRelatorio implements Export, WithMultipleSheets
{
    /** @param  list<array<string, mixed>>  $blocos */
    public function __construct(
        private readonly Relatorio $relatorio,
        private readonly array $blocos,
    ) {}

    /** @return list<object> */
    public function sheets(): array
    {
        // Nomes reservados: um bloco chamado "Resumo" ou "Gráficos" leva sufixo.
        $usados = ['resumo' => 1, mb_strtolower(FolhaDeGraficos::TITULO) => 1];
        $dados = [];
        $graficos = [];

        foreach ($this->blocos as $bloco) {
            $tipo = $bloco['tipo'] ?? null;

            // Texto e numeros ficam no resumo: uma folha com uma linha so nao
            // diz nada que o resumo nao diga.
            if ($tipo === TipoBlocoRelatorio::Texto->value || $tipo === TipoBlocoRelatorio::Numero->value) {
                continue;
            }

            $titulo = self::tituloUnico((string) ($bloco['titulo'] ?? 'Bloco'), $usados);
            $colunas = (array) ($bloco['columns'] ?? []);
            $linhas = (array) ($bloco['rows'] ?? []);
            $dados[] = new FolhaDeBloco($titulo, $colunas, $linhas);

            if ($tipo === TipoBlocoRelatorio::Grafico->value && isset($bloco['grafico']) && $linhas !== []) {
                $graficos[] = [
                    'folha' => $titulo,
                    'titulo' => (string) ($bloco['titulo'] ?? $titulo),
                    'tipo' => (string) ($bloco['grafico']['tipo'] ?? 'coluna'),
                    'linhas' => count($linhas),
                    'series' => max(count($colunas) - 1, 1),
                ];
            }
        }

        return [
            new FolhaDeResumo($this->relatorio, $this->blocos),
            ...($graficos !== [] ? [new FolhaDeGraficos($graficos)] : []),
            ...$dados,
        ];
    }

    /**
     * O Excel limita o titulo de uma folha a 31 caracteres e exige nomes
     * unicos: corta e desambigua por sufixo quando dois blocos cortam para o
     * mesmo nome.
     *
     * @param  array<string, int>  $usados
     */
    private static function tituloUnico(string $bruto, array &$usados): string
    {
        $limpo = trim((string) preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $bruto));
        $limpo = $limpo === '' ? 'Bloco' : $limpo;
        $base = mb_substr($limpo, 0, 31);
        $chave = mb_strtolower($base);

        if (! isset($usados[$chave])) {
            $usados[$chave] = 1;

            return $base;
        }

        $usados[$chave]++;
        $sufixo = ' ('.$usados[$chave].')';

        return mb_substr($base, 0, 31 - mb_strlen($sufixo)).$sufixo;
    }
}
