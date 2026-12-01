<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support\Automatica;

use Filament\Relatorios\Tests\Support\Automatica\Pages\ListarEncomendas;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** O ecra de teste da fonte automatica, com um exemplo de cada tipo de coluna. */
class EncomendaResource extends Resource
{
    protected static ?string $model = Encomenda::class;

    protected static ?string $navigationLabel = 'Encomendas';

    protected static ?string $pluralModelLabel = 'encomendas';

    protected static string|\UnitEnum|null $navigationGroup = 'Vendas';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('codigo')->label('Código')->searchable(),
            TextColumn::make('estado')->label('Estado')->badge(),
            TextColumn::make('canal')->label('Canal'),
            TextColumn::make('cliente.nome')->label('Cliente')->searchable(),
            TextColumn::make('total')->label('Total')->money('MZN')->summarize(Sum::make()),
            TextColumn::make('quantidade')->label('Quantidade')->numeric(),
            TextColumn::make('numero')->label('Número'),
            IconColumn::make('urgente')->label('Urgente')->boolean(),
            TextColumn::make('feita_em')->label('Feita em')->dateTime(),
            TextColumn::make('origem')->label('Origem')->state(fn (): string => 'Loja'),
            TextColumn::make('segredo')->label('Segredo'),
            TextColumn::make('notas')->label('Notas')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('cliente.morada')->label('Morada'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListarEncomendas::route('/')];
    }
}
