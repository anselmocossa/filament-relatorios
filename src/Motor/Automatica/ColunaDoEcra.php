<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Automatica;

use Filament\Relatorios\Motor\DTO\RotuloDeRelacao;

/**
 * Uma coluna da lista de um ecra, ja lida e classificada: o que pode ser no
 * relatorio (categoria, medida, data ou so detalhe) e a coluna real da base
 * por onde se agrupa ou se soma.
 *
 * `nome` e o nome da coluna no ecra (cliente.nome); `coluna` e a coluna da
 * tabela base (cliente_id numa relacao).
 */
final class ColunaDoEcra
{
    public const CATEGORIA = 'categoria';

    public const MEDIDA = 'medida';

    public const DATA = 'data';

    public const DETALHE = 'detalhe';

    public const TEXTO = 'texto';

    public const NUMERO = 'numero';

    public const BOOLEANO = 'booleano';

    public const LISTA = 'lista';

    public const RELACAO = 'relacao';

    public const OUTRO = 'outro';

    /** @param  array<string, string>|null  $rotulosDosValores */
    public function __construct(
        public readonly string $nome,
        public readonly string $rotulo,
        public readonly string $papel,
        public readonly string $coluna,
        public readonly string $tipo = self::TEXTO,
        public readonly ?RotuloDeRelacao $relacao = null,
        public readonly ?array $rotulosDosValores = null,
    ) {}

    /** A chave na fonte: o nome do ecra sem pontos (cliente_nome). */
    public function chave(): string
    {
        return str_replace('.', '_', $this->nome);
    }
}
