<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support\Automatica;

use Illuminate\Contracts\Auth\Authenticatable;

/** Como as do Shield: ver a lista pede ViewAny:Encomenda. */
class PoliticaDasEncomendas
{
    public function viewAny(Authenticatable $quem): bool
    {
        return $quem->can('ViewAny:Encomenda');
    }
}
