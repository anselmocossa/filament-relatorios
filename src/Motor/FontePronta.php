<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

/**
 * Fonte que o assistente nao constroi: a empresa recebe o relatorio ja feito
 * (os rankings do Escola, por exemplo). Fica fora da lista de fontes do
 * assistente, a nao ser no relatorio que ja a usa.
 */
interface FontePronta
{
    /**
     * A tabela ja feita, para a empresa e a configuracao do bloco.
     *
     * @param  array<string, mixed>  $config
     * @return array{columns: array<string, string>, rows: list<array<string, mixed>>}
     */
    public function quadroPronto(string $tenantId, array $config): array;
}
