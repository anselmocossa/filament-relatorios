<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores\Omissao;

use Filament\Relatorios\Ligadores\RegraDeAprovacao;

final class SemRegraDeAprovacao implements RegraDeAprovacao
{
    public function disponivel(): bool
    {
        return false;
    }

    public function aprovado(array $notas): bool
    {
        return false;
    }
}
