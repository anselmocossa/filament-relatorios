<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores\Omissao;

use Carbon\CarbonImmutable;
use Filament\Relatorios\Ligadores\Periodos;

final class SemPeriodosProprios implements Periodos
{
    public function opcoes(): array
    {
        return [];
    }

    public function omissao(): ?string
    {
        return null;
    }

    public function resolver(string $periodo, CarbonImmutable $agora): ?array
    {
        return null;
    }
}
