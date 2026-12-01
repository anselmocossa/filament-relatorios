<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\DTO;

/**
 * Pedido de filtro de data: o periodo escolhido e a coluna de data do dominio
 * a que se aplica. `de`/`ate` (Y-m-d) so contam quando o periodo e intervalo
 * fixo ou "perguntar ao executar".
 */
final class PedidoDePeriodo
{
    public function __construct(
        public readonly string $colunaDeData,
        public readonly string $periodo,
        public readonly ?string $de = null,
        public readonly ?string $ate = null,
    ) {}
}
