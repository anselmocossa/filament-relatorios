<?php

declare(strict_types=1);

namespace Filament\Relatorios;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** As horas que se mostram e se gravam no agendador, no fuso do projecto. */
final class Tempo
{
    public static function fuso(): string
    {
        return (string) (config('relatorios.fuso') ?: config('app.timezone'));
    }

    public static function agora(): CarbonImmutable
    {
        return CarbonImmutable::now(self::fuso());
    }

    public static function em(?CarbonInterface $momento): ?CarbonImmutable
    {
        return $momento === null ? null : CarbonImmutable::instance($momento)->setTimezone(self::fuso());
    }
}
