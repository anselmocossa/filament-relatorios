<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support\Automatica;

use Filament\Relatorios\Tests\Support\Automatica\Pages\ListarVendas;
use Filament\Relatorios\Tests\Support\Venda;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** O ecra das vendas (tabela com tenant_id), sem politica: para o isolamento e para a fonte declarada ganhar. */
class VendaResource extends Resource
{
    protected static ?string $model = Venda::class;

    protected static ?string $navigationLabel = 'Vendas';

    protected static string|\UnitEnum|null $navigationGroup = 'Vendas';

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('loja')->label('Loja'),
            TextColumn::make('valor')->label('Valor')->money('MZN'),
            TextColumn::make('quantidade')->label('Quantidade')->numeric(),
            TextColumn::make('vendida_em')->label('Vendida em')->dateTime(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListarVendas::route('/')];
    }
}
