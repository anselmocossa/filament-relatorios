<?php

declare(strict_types=1);

namespace Filament\Relatorios\Enums;

use Filament\Relatorios\Textos;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Quem ve um relatorio: so quem o fez, a escola toda, ou os papeis
 * escolhidos.
 *
 * Com "Visivel para os papeis" e a lista vazia, trata-se como "Da escola":
 * uma lista vazia nunca tranca ninguem. Por cima disto manda sempre a
 * permissao do dominio: sem permissao para ver as notas, nao ha relatorio de
 * notas que as mostre.
 */
enum DisponibilidadeRelatorio: string implements HasColor, HasIcon, HasLabel
{
    case Privado = 'privado';
    case Instituicao = 'instituicao';
    case Papeis = 'papeis';

    public function getLabel(): string
    {
        return match ($this) {
            self::Privado => 'Só meu',
            self::Instituicao => 'Da '.Textos::empresa(),
            self::Papeis => 'Visível para os papéis',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Privado => 'gray',
            self::Instituicao => 'success',
            self::Papeis => 'info',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Privado => 'heroicon-o-lock-closed',
            self::Instituicao => 'heroicon-o-building-library',
            self::Papeis => 'heroicon-o-user-group',
        };
    }

    /**
     * O mapa valor => rotulo, como nos outros enums da casa.
     *
     * @return array<string, string>
     */
    public static function opcoes(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $caso): array => [$caso->value => $caso->getLabel()])->all();
    }
}
