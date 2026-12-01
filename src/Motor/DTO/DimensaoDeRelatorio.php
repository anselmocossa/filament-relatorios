<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\DTO;

/**
 * Uma dimensao agrupavel de um dominio: o "agrupado por" do assistente e o
 * GROUP BY seguro do MotorDeConsulta.
 *
 * `coluna` e sempre uma coluna real da tabela base, nunca texto vindo do
 * pedido. Numa dimensao temporal (dia/mes/ano) a truncagem SQL vem resolvida
 * em `expressaoDoSelect`, escrita pelo proprio dominio.
 *
 * `rotuloDeRelacao` marca uma dimensao que agrupa por chave estrangeira;
 * `rotulosDosValores` marca uma dimensao com codigos (sexo, estado): o GROUP
 * BY fica na coluna e o motor troca o codigo pelo rotulo em PHP, deixando o
 * codigo em `dimensao_id` para o detalhe filtrar.
 */
final class DimensaoDeRelatorio
{
    public const CATEGORIA = 'categoria';

    public const TEMPORAL = 'temporal';

    /** @param  array<string, string>|null  $rotulosDosValores */
    public function __construct(
        public readonly string $chave,
        public readonly string $rotulo,
        public readonly string $coluna,
        public readonly string $tipo = self::CATEGORIA,
        public readonly ?string $expressaoDoSelect = null,
        public readonly ?RotuloDeRelacao $rotuloDeRelacao = null,
        public readonly ?array $rotulosDosValores = null,
        public readonly string $rotuloVazio = 'Sem valor',
    ) {}

    public function eTemporal(): bool
    {
        return $this->tipo === self::TEMPORAL;
    }

    public function temRelacao(): bool
    {
        return $this->rotuloDeRelacao !== null;
    }

    public function temRotulosDeValores(): bool
    {
        return $this->rotulosDosValores !== null;
    }

    /** A expressao que vai a SELECT, GROUP BY e ORDER BY. */
    public function expressaoDaConsulta(): string
    {
        return $this->expressaoDoSelect ?? $this->coluna;
    }

    public function rotuloDe(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return $this->rotuloVazio;
        }

        $codigo = (string) $valor;

        if (isset($this->rotulosDosValores[$codigo])) {
            return $this->rotulosDosValores[$codigo];
        }

        $humanizado = trim(str_replace('_', ' ', $codigo));

        if ($humanizado === '') {
            return $this->rotuloVazio;
        }

        return mb_strtoupper(mb_substr($humanizado, 0, 1)).mb_substr($humanizado, 1);
    }
}
