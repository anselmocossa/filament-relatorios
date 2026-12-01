<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Excepcoes;

use RuntimeException;

/**
 * Formula de coluna calculada recusada: campo fora da lista branca, funcao
 * nao registada, sintaxe invalida (um ';', uma subconsulta) ou resultado que
 * nao e numero. Lancada na validacao, a consulta nem chega a correr.
 */
final class FormulaInsegura extends RuntimeException {}
