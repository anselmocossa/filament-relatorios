<?php

declare(strict_types=1);

namespace Filament\Relatorios\Models\Concerns;

use Filament\Relatorios\Ligadores\Empresa;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cada linha do centro pertence a uma empresa: o ligador Empresa poe o filtro
 * (escopo global 'tenant') e preenche a coluna nos registos novos. O codigo
 * do centro ainda filtra a empresa a mao onde precisa de passar por cima.
 */
trait DaEmpresa
{
    protected static function bootDaEmpresa(): void
    {
        static::creating(function ($modelo): void {
            app(Empresa::class)->preencher($modelo);
        });

        static::addGlobalScope('tenant', function (Builder $consulta): void {
            app(Empresa::class)->escopo($consulta);
        });
    }
}
