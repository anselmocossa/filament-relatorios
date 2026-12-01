<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support\Automatica\Pages;

use Filament\Relatorios\Tests\Support\Automatica\ClienteDeTesteResource;
use Filament\Resources\Pages\ListRecords;

class ListarClientes extends ListRecords
{
    protected static string $resource = ClienteDeTesteResource::class;
}
