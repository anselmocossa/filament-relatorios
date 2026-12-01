<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores;

/**
 * A medida «Aprovacao»: se um aluno com estas notas fica aprovado. Sem esta
 * regra a medida nao se oferece.
 */
interface RegraDeAprovacao
{
    public function disponivel(): bool;

    /** @param  list<float|int>  $notas */
    public function aprovado(array $notas): bool;
}
