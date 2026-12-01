<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Assistente\Concerns;

use Filament\Forms\Components\CheckboxList;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;

/**
 * Passo 5, detalhe: uma lista de colunas por dominio usado, com pesquisa e
 * marcar tudo, como na troca de dados. E gravada em
 * `detalhe_por_dominio.{chave}` e copiada para as colunas do detalhe de todos
 * os blocos desse dominio.
 */
trait ConstroiPassoDetalhe
{
    protected function passoDetalhe(): Step
    {
        return Step::make('Detalhe')
            ->icon('heroicon-o-magnifying-glass-plus')
            ->schema(fn (Get $get): array => collect($this->dominiosUsados((array) ($get('blocos') ?? [])))
                ->map(function (string $chave): CheckboxList {
                    $dominio = $this->dominioDe($chave);
                    $colunas = $dominio?->colunasDoDetalhe() ?? [];

                    return CheckboxList::make("detalhe_por_dominio.{$chave}")
                        ->label('Colunas de detalhe de '.($dominio?->rotulo() ?? $chave))
                        ->options($colunas)
                        ->searchable()
                        ->bulkToggleable()
                        ->columns(2)
                        ->default(array_slice(array_keys($colunas), 0, 4));
                })
                ->values()
                ->all());
    }
}
