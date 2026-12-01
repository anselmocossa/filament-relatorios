<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support\Automatica;

use Filament\Relatorios\Tests\Support\Automatica\Pages\ListarClientes;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ClienteDeTesteResource extends Resource
{
    protected static ?string $model = ClienteDeTeste::class;

    protected static ?string $navigationLabel = 'Clientes';

    protected static string|\UnitEnum|null $navigationGroup = 'Vendas';

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('nome')->label('Nome')->searchable(),
            TextColumn::make('nuit')->label('NUIT'),
            TextColumn::make('created_at')->label('Criado em')->date(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListarClientes::route('/')];
    }
}
