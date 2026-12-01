<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores;

use Carbon\CarbonImmutable;

/**
 * Periodos proprios do projecto, alem dos do plugin (hoje, mes corrente...).
 * O Escola junta o «Ano lectivo em curso».
 */
interface Periodos
{
    /** @return array<string, string> chave => rotulo */
    public function opcoes(): array;

    /** O periodo que o assistente propoe num relatorio novo; null para o do plugin. */
    public function omissao(): ?string;

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null null quando a chave nao e deste ligador */
    public function resolver(string $periodo, CarbonImmutable $agora): ?array;
}
