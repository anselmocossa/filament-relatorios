<?php

declare(strict_types=1);

use Filament\QueryBuilder\Forms\Components\RuleBuilder;
use Filament\Relatorios\Compat\ArvoreDeRegras;
use Filament\Relatorios\Motor\MotorDeConsulta;

it('da o construtor de regras e poe os tectos do motor quando o Filament os tem', function (): void {
    $regras = ArvoreDeRegras::make('filtros');

    expect($regras)->toBeInstanceOf(RuleBuilder::class)
        ->and($regras->getName())->toBe('filtros');

    if (method_exists($regras, 'getMaxRules')) {
        expect($regras->getMaxRules())->toBe(MotorDeConsulta::MAXIMO_DE_REGRAS);
    }
});
