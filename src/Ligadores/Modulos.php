<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores;

use UnitEnum;

/** Diz se o modulo de uma fonte esta ligado na empresa actual. */
interface Modulos
{
    public function activo(UnitEnum|string|null $modulo): bool;
}
