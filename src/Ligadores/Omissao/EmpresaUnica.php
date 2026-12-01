<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores\Omissao;

use Filament\Relatorios\Ligadores\Empresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Projecto sem empresas: todos os relatorios sao da mesma, com um id fixo. */
final class EmpresaUnica implements Empresa
{
    public const ID = '00000000-0000-0000-0000-000000000000';

    public function actual(): ?string
    {
        return $this->id();
    }

    public function id(): string
    {
        return (string) config('relatorios.empresa_unica', self::ID);
    }

    public function nome(?string $id = null): string
    {
        return (string) config('app.name');
    }

    public function definir(string $id): bool
    {
        return $id === $this->id();
    }

    public function trancar(string $id): void {}

    public function escopo(Builder $consulta): void {}

    public function preencher(Model $modelo): void
    {
        if (! $modelo->getAttribute('tenant_id')) {
            $modelo->setAttribute('tenant_id', $this->id());
        }
    }
}
