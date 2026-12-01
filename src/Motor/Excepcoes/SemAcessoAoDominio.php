<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Excepcoes;

use RuntimeException;

/**
 * Falha fechada do portao: dominio desconhecido, modulo desligado na escola
 * ou permissao em falta.
 */
final class SemAcessoAoDominio extends RuntimeException {}
