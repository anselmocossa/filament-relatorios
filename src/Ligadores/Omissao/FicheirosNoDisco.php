<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores\Omissao;

use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Ligadores\Ficheiros;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/** Os ficheiros no disco da configuracao, numa pasta por empresa. */
final class FicheirosNoDisco implements Ficheiros
{
    public function __construct(private readonly Empresa $empresa) {}

    public function disco(): Filesystem
    {
        return Storage::disk(config('relatorios.disco') ?: config('filesystems.default'));
    }

    public function caminho(string $relativo): string
    {
        $pasta = trim((string) config('relatorios.pasta', 'relatorios'), '/');

        return $pasta.'/'.$this->empresa->id().'/'.ltrim($relativo, '/');
    }
}
