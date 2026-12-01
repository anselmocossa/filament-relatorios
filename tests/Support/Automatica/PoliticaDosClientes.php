<?php

declare(strict_types=1);

namespace Filament\Reports\Tests\Support\Automatica;

use Illuminate\Contracts\Auth\Authenticatable;

class PoliticaDosClientes
{
    public function viewAny(Authenticatable $quem): bool
    {
        return $quem->can('ViewAny:ClienteDeTeste');
    }
}
