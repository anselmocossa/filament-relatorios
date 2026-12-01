<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores;

use Illuminate\Contracts\Filesystem\Filesystem;

/** Onde ficam os ficheiros das corridas (PDF e Excel). */
interface Ficheiros
{
    public function disco(): Filesystem;

    /** O caminho no disco, ja dentro da pasta da empresa actual. */
    public function caminho(string $relativo): string;
}
