<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

/**
 * Um dominio cujas linhas ja vem calculadas (a nota final, por exemplo).
 * O agrupamento faz-se em PHP sobre estas linhas, nao por GROUP BY.
 */
interface FonteDeLinhas
{
    /**
     * Uma linha por facto. As chaves sao as dimensoes e as metricas declaradas.
     *
     * @return list<array<string, mixed>>
     */
    public function linhas(string $tenantId): array;
}
