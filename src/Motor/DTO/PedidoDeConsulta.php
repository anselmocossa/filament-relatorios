<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\DTO;

/**
 * O pedido completo que o MotorDeConsulta recebe: dimensao, metricas e conta,
 * filtros em cascata (relatorio e depois bloco) e o periodo.
 *
 * `agregar=false` devolve as linhas cruas, sem GROUP BY, para o detalhe ou
 * para colunas calculadas linha a linha; `agregar=true` agrupa pela dimensao
 * e as colunas calculadas passam a medidas sobre os totais, o que evita a
 * media de medias.
 *
 * `filtrosDoRelatorio` e `filtrosDoBloco` sao a LISTA CRUA de nos de regra
 * como o QueryBuilderScope a espera, nunca envolvida num ['rules' => ...]: e
 * exactamente o que fica gravado em relatorios.filtros e blocos_relatorio.filtros.
 */
final class PedidoDeConsulta
{
    /**
     * @param  list<EscolhaDeMetrica>  $metricas
     * @param  list<array{type: string, data: array<string, mixed>}>  $filtrosDoRelatorio
     * @param  list<array{type: string, data: array<string, mixed>}>  $filtrosDoBloco
     * @param  list<ColunaCalculada>  $colunasCalculadas
     */
    public function __construct(
        public readonly ?string $dimensao,
        public readonly array $metricas,
        public readonly bool $agregar = true,
        public readonly array $filtrosDoRelatorio = [],
        public readonly array $filtrosDoBloco = [],
        public readonly ?PedidoDePeriodo $periodo = null,
        public readonly array $colunasCalculadas = [],
        public readonly ?string $grupo = null,
    ) {}
}
