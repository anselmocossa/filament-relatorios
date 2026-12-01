<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support\Automatica\Pages;

use Filament\Relatorios\Tests\Support\Automatica\RecursoQueRebenta;
use Filament\Resources\Pages\ListRecords;

class ListarQueRebenta extends ListRecords
{
    protected static string $resource = RecursoQueRebenta::class;
}
