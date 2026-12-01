<?php

declare(strict_types=1);

namespace Filament\Reports\Ligadores\Omissao;

use Filament\Reports\Ligadores\RegraDeAprovacao;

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
