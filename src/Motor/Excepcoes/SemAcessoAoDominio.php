<?php

declare(strict_types=1);

namespace Filament\Reports\Motor\Excepcoes;

use RuntimeException;

/**
 * Falha fechada do portao: dominio desconhecido, modulo desligado na escola
 * ou permissao em falta.
 */
class SemAcessoAoDominio extends RuntimeException {}
