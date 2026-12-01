<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support;

use Filament\Relatorios\Ligadores\Modulos;
use UnitEnum;

/** Ligador de teste: so o modulo «vendas» esta ligado. */
class SoUmModulo implements Modulos
{
    public function activo(UnitEnum|string|null $modulo): bool
    {
        return $modulo === null || $modulo === 'vendas';
    }
}
