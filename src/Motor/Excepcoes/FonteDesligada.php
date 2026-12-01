<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Excepcoes;

/**
 * A fonte automatica do relatorio existe (o ecra esta no painel) mas esta
 * desligada: pelo programador, pela empresa ou por ter saido do tecto. O
 * relatorio fica, nao executa, e volta quando se liga de novo.
 */
final class FonteDesligada extends SemAcessoAoDominio
{
    public static function daChave(string $chave): self
    {
        return new self("A fonte deste relatório está desligada ({$chave}).");
    }
}
