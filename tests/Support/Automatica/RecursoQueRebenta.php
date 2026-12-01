<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support\Automatica;

use Filament\Relatorios\Tests\Support\Automatica\Pages\ListarQueRebenta;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use RuntimeException;

/** Um ecra cuja tabela so se monta dentro de um pedido: fica fora da fonte automatica. */
class RecursoQueRebenta extends Resource
{
    protected static ?string $model = Encomenda::class;

    public static function table(Table $table): Table
    {
        throw new RuntimeException('Esta tabela precisa do pedido.');
    }

    public static function getPages(): array
    {
        return ['index' => ListarQueRebenta::route('/')];
    }
}
