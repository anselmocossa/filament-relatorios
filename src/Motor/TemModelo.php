<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Illuminate\Database\Eloquent\Model;

/**
 * Uma fonte que diz o modelo que le. Uma fonte declarada com o mesmo modelo
 * de um ecra ganha a fonte automatica desse ecra: so aparece a declarada.
 */
interface TemModelo
{
    /** @return class-string<Model> */
    public function modelo(): string;
}
