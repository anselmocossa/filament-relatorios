<?php

declare(strict_types=1);

namespace Filament\Relatorios;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Quem pode o que no centro. As permissoes sao cadeias do Shield (ou de
 * qualquer Gate) lidas da configuracao; quem tem o papel de topo pode tudo.
 */
final class Acesso
{
    /** @return class-string<Authenticatable> */
    public static function modeloDoUtilizador(): string
    {
        return (string) (config('relatorios.utilizador') ?: config('auth.providers.users.model'));
    }

    public static function eUtilizador(mixed $quem): bool
    {
        return $quem instanceof Authenticatable && is_a($quem, self::modeloDoUtilizador());
    }

    public static function podeTudo(mixed $quem): bool
    {
        $papel = config('relatorios.permissoes.pode_tudo', 'super_admin');

        return self::eUtilizador($quem)
            && $papel !== null
            && method_exists($quem, 'hasRole')
            && $quem->hasRole($papel);
    }

    public static function pode(mixed $quem, string $permissao): bool
    {
        return self::eUtilizador($quem) && (self::podeTudo($quem) || $quem->can($permissao));
    }

    /**
     * Os ids dos papeis da conta (Spatie), para os relatorios visiveis por
     * papel. Sem papeis no projecto, nenhum.
     *
     * @return list<int>
     */
    public static function papeisDe(Authenticatable $quem): array
    {
        if (! method_exists($quem, 'roles')) {
            return [];
        }

        return $quem->roles->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
    }

    public static function verCentro(mixed $quem): bool
    {
        return self::pode($quem, (string) config('relatorios.permissoes.ver_centro', 'View:CentroDeRelatorios'));
    }

    public static function gerir(mixed $quem): bool
    {
        return self::pode($quem, (string) config('relatorios.permissoes.gerir', 'Gerir:Relatorio'));
    }
}
