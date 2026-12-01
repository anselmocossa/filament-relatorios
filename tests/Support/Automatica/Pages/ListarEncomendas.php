<?php

declare(strict_types=1);

namespace Filament\Reports\Tests\Support\Automatica\Pages;

use Filament\Reports\Tests\Support\Automatica\EncomendaResource;
use Filament\Resources\Pages\ListRecords;

class ListarEncomendas extends ListRecords
{
    protected static string $resource = EncomendaResource::class;
}
