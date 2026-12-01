<?php

declare(strict_types=1);

namespace Filament\Relatorios\Compat;

use Filament\QueryBuilder\Forms\Components\RuleBuilder;
use Filament\Relatorios\Motor\MotorDeConsulta;

/**
 * O construtor de regras dos filtros com os tectos do motor no ecra.
 *
 * O maxRules() e o maxNestingDepth() so existem nas versoes mais novas do
 * Filament 5: nas outras (o 4 e o 5 ate ao 5.6) o ecra fica sem tecto e quem
 * corta e o MotorDeConsulta, que recusa a arvore acima dos mesmos limites.
 */
final class ArvoreDeRegras
{
    public static function make(string $nome): RuleBuilder
    {
        $regras = RuleBuilder::make($nome);

        if (method_exists($regras, 'maxRules')) {
            $regras->maxRules(MotorDeConsulta::MAXIMO_DE_REGRAS);
        }

        if (method_exists($regras, 'maxNestingDepth')) {
            $regras->maxNestingDepth(MotorDeConsulta::PROFUNDIDADE_MAXIMA);
        }

        return $regras;
    }
}
