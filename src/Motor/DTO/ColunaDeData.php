<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\DTO;

/**
 * Uma coluna de data candidata ao periodo do relatorio: a entrada na escola
 * ou a confirmacao da matricula, por exemplo, escolhivel quando o dominio
 * expuser mais do que uma.
 */
final class ColunaDeData
{
    public function __construct(
        public readonly string $chave,
        public readonly string $rotulo,
        public readonly string $coluna,
    ) {}
}
