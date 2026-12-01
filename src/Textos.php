<?php

declare(strict_types=1);

namespace Filament\Relatorios;

/** As palavras que mudam de projecto para projecto nos textos do centro. */
final class Textos
{
    /** Como se chama a empresa: «escola» no Escola, «empresa» por omissao. */
    public static function empresa(): string
    {
        return (string) config('relatorios.textos.empresa', 'empresa');
    }
}
