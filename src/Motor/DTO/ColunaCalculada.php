<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\DTO;

/**
 * Uma coluna calculada: a formula corre no AvaliadorDeFormulas contra a lista
 * branca de campos do dominio. Nome em portugues dado por quem cria o
 * relatorio; nunca eval, nunca SQL.
 */
final class ColunaCalculada
{
    public function __construct(
        public readonly string $chave,
        public readonly string $rotulo,
        public readonly string $formula,
    ) {}
}
