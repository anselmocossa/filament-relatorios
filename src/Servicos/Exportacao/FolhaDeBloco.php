<?php

declare(strict_types=1);

namespace Filament\Relatorios\Servicos\Exportacao;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * A folha de UM bloco. Recebe sempre as colunas e as linhas ja compostas,
 * venha o bloco de uma tabela ou de um grafico: nunca sabe de onde veio, so
 * desenha o par que lhe dao.
 *
 * Os graficos nao vivem aqui: ficam todos juntos na folha "Gráficos",
 * ligados a estas celulas.
 */
final class FolhaDeBloco implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    /**
     * @param  array<string, string>  $colunas  chave => rotulo, pela ordem de exportacao
     * @param  list<array<string, mixed>>  $linhas
     */
    public function __construct(
        private readonly string $titulo,
        private readonly array $colunas,
        private readonly array $linhas,
    ) {}

    public function title(): string
    {
        return $this->titulo;
    }

    /** @return list<string> */
    public function headings(): array
    {
        return array_values($this->colunas);
    }

    /** @return list<list<mixed>> */
    public function array(): array
    {
        $chaves = array_keys($this->colunas);

        return collect($this->linhas)
            ->map(fn (array $linha): array => collect($chaves)->map(fn (string $chave): mixed => $linha[$chave] ?? null)->all())
            ->all();
    }
}
