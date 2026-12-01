<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Excepcoes;

use RuntimeException;

/**
 * O relatorio pergunta o periodo ao executar e ainda ninguem respondeu: quem
 * chama (a pagina ou a exportacao) pede o intervalo antes de repetir.
 */
final class PeriodoPorResponder extends RuntimeException {}
