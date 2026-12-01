<?php

declare(strict_types=1);

namespace Filament\Relatorios\Servicos\Graficos;

/**
 * A paleta unica dos graficos do centro de relatorios: ecra, PDF e Excel.
 */
final class PaletaDosGraficos
{
    /** @return list<array{int, int, int}> */
    public static function rgb(): array
    {
        return [
            [59, 130, 246],
            [16, 185, 129],
            [245, 158, 11],
            [239, 68, 68],
            [139, 92, 246],
            [236, 72, 153],
        ];
    }

    /** @return list<string> */
    public static function hex(): array
    {
        return array_map(
            fn (array $rgb): string => sprintf('%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]),
            self::rgb(),
        );
    }

    /** @return list<string> */
    public static function preenchimento(): array
    {
        return array_map(
            fn (array $rgb): string => sprintf('rgba(%d, %d, %d, 0.75)', $rgb[0], $rgb[1], $rgb[2]),
            self::rgb(),
        );
    }

    /** @return list<string> */
    public static function contorno(): array
    {
        return array_map(
            fn (array $rgb): string => sprintf('rgb(%d, %d, %d)', $rgb[0], $rgb[1], $rgb[2]),
            self::rgb(),
        );
    }
}
