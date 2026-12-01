<?php

declare(strict_types=1);

namespace Filament\Reports\Ligadores\Omissao;

use Filament\Reports\Ligadores\Modulos;
use UnitEnum;

/** Projecto sem modulos: todas as fontes estao ligadas. */
final class TodosOsModulos implements Modulos
{
    public function activo(UnitEnum|string|null $modulo): bool
    {
        return true;
    }
}
