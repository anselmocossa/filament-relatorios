<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\DTO;

/**
 * Uma relacao navegavel de um dominio: alimenta o RelationshipConstraint do
 * construtor de filtros e as colunas do detalhe.
 *
 * `modelo` e o modelo BASE do dominio, nunca o relacionado: e o que o
 * RelationshipConstraint::model() exige fora de uma tabela do Filament.
 */
final class RelacaoDeRelatorio
{
    public function __construct(
        public readonly string $chave,
        public readonly string $rotulo,
        public readonly string $relacao,
        public readonly string $modelo,
        public readonly string $atributoDoTitulo,
    ) {}
}
