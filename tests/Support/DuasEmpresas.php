<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support;

use Filament\Relatorios\Ligadores\Empresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Um projecto com varias empresas: a actual muda com definir(). */
final class DuasEmpresas implements Empresa
{
    public const A = 'empresa-a';

    public const B = 'empresa-b';

    private string $actual = self::A;

    public function actual(): ?string
    {
        return $this->actual;
    }

    public function id(): string
    {
        return $this->actual;
    }

    public function nome(?string $id = null): string
    {
        return 'Empresa '.($id ?? $this->actual);
    }

    public function definir(string $id): bool
    {
        $this->actual = $id;

        return true;
    }

    public function trancar(string $id): void {}

    public function escopo(Builder $consulta): void
    {
        $consulta->where($consulta->getModel()->qualifyColumn('tenant_id'), $this->actual);
    }

    public function preencher(Model $modelo): void
    {
        if (! $modelo->getAttribute('tenant_id')) {
            $modelo->setAttribute('tenant_id', $this->actual);
        }
    }
}
