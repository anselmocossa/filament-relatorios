<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Uma fonte que decide sozinha quem a pode ver, em vez de uma permissao so.
 * A fonte automatica segue a regra do ecra de onde vem.
 */
interface DecideOAcesso
{
    public function podeVer(?Authenticatable $quem): bool;
}
