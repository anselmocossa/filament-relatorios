<?php

declare(strict_types=1);

namespace Filament\Relatorios\Servicos\Exportacao;

use Filament\Relatorios\Enums\TipoBlocoRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Ligadores\CabecalhoDosDocumentos;
use Filament\Relatorios\Models\Relatorio;
use Filament\Relatorios\Tempo;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * A folha "Resumo", sempre a PRIMEIRA: quem e o relatorio (nome, descricao,
 * autor, quando foi gerado) e a lista dos blocos, pela ordem em que aparecem.
 *
 * Sem WithHeadings de proposito: o conteudo e misto, e o cabecalho "Bloco |
 * Tipo" entra como uma LINHA, nao como o cabecalho da folha inteira.
 *
 * Por cima, o logotipo e o nome da escola, como em todos os documentos da
 * escola (pedido do Boss de 27/11/2026). Fica so no resumo: as folhas dos
 * blocos sao os dados dos graficos, que apontam para as celulas delas.
 */
final class FolhaDeResumo implements FromArray, ShouldAutoSize, WithCustomStartCell, WithEvents, WithTitle
{
    /** @param  list<array<string, mixed>>  $blocos */
    public function __construct(
        private readonly Relatorio $relatorio,
        private readonly array $blocos,
    ) {}

    public function title(): string
    {
        return 'Resumo';
    }

    /** As duas primeiras linhas sao do cabecalho da escola. */
    public function startCell(): string
    {
        return 'A4';
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $evento): void {
                $folha = $evento->sheet->getDelegate();
                // A empresa da corrida, a mesma de onde vem o logotipo.
                $coluna = app(CabecalhoDosDocumentos::class)
                    ->cabecalhoNoExcel($folha, (string) $this->relatorio->tenant_id, $this->relatorio->nome, 'B');

                // Juntado a coluna seguinte, para o nome comprido nao alargar a coluna dos valores.
                $folha->mergeCells("{$coluna}1:".chr(ord($coluna) + 1).'1')
                    ->mergeCells("{$coluna}2:".chr(ord($coluna) + 1).'2');
            },
        ];
    }

    /** @return list<list<mixed>> */
    public function array(): array
    {
        $linhas = [
            ['Relatório', $this->relatorio->nome],
            ['Descrição', $this->relatorio->descricao ?? 'sem dados'],
            ['Tipo', $this->relatorio->tipo instanceof TipoRelatorio ? $this->relatorio->tipo->getLabel() : (string) $this->relatorio->tipo],
            ['Autor', $this->relatorio->autor?->name ?? 'sem dados'],
            ['Gerado em', Tempo::agora()->format('d/m/Y H:i')],
        ];

        // Os numeros vivem aqui, com o valor: uma folha so para cada um era
        // uma tabela de uma linha.
        $numeros = array_filter($this->blocos, fn (array $b): bool => ($b['tipo'] ?? null) === TipoBlocoRelatorio::Numero->value);

        if ($numeros !== []) {
            $linhas[] = [];
            $linhas[] = ['Indicador', 'Valor'];

            foreach ($numeros as $numero) {
                $linhas[] = [(string) ($numero['titulo'] ?? 'Indicador'), $numero['rows'][0]['valor'] ?? null];
            }
        }

        $linhas[] = [];
        $linhas[] = ['Bloco', 'Tipo'];

        foreach ($this->blocos as $bloco) {
            $linhas[] = [
                (string) ($bloco['titulo'] ?? 'sem dados'),
                TipoBlocoRelatorio::tryFrom((string) ($bloco['tipo'] ?? ''))?->getLabel() ?? (string) ($bloco['tipo'] ?? ''),
            ];
        }

        return $linhas;
    }
}
