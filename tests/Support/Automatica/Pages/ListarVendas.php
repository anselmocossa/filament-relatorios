<?php

declare(strict_types=1);

namespace Filament\Reports\Tests\Support\Automatica\Pages;

use Filament\Reports\Tests\Support\Automatica\VendaResource;
use Filament\Resources\Pages\ListRecords;

class ListarVendas extends ListRecords
{
    protected static string $resource = VendaResource::class;
}
