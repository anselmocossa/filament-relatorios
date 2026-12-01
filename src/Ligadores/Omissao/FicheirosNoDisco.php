<?php

declare(strict_types=1);

namespace Filament\Reports\Ligadores\Omissao;

use Filament\Reports\Ligadores\Empresa;
use Filament\Reports\Ligadores\Ficheiros;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/** Os ficheiros no disco da configuracao, numa pasta por empresa. */
final class FicheirosNoDisco implements Ficheiros
{
    public function __construct(private readonly Empresa $empresa) {}

    public function disco(): Filesystem
    {
        return Storage::disk(config('reports.disco') ?: config('filesystems.default'));
    }

    public function caminho(string $relativo): string
    {
        $pasta = trim((string) config('reports.pasta', 'reports'), '/');

        return $pasta.'/'.$this->empresa->id().'/'.ltrim($relativo, '/');
    }
}
