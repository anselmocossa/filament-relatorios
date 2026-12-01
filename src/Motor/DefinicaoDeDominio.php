<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Filament\QueryBuilder\Constraints\Constraint;
use Filament\Relatorios\Motor\DTO\ColunaDeData;
use Filament\Relatorios\Motor\DTO\DimensaoDeRelatorio;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Motor\DTO\RelacaoDeRelatorio;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * O contrato de um dominio do centro de relatorios: os alunos, as matriculas,
 * as turmas. Cada um e uma classe propria, registada em config/relatorios.php.
 *
 * Um dominio le UM modelo base. As relacoes declaradas servem para filtrar e
 * para o detalhe, nunca para trazer colunas de outro modelo para dentro do
 * agrupamento.
 */
interface DefinicaoDeDominio
{
    /** Chave estavel do dominio (ex.: 'alunos'), gravada em blocos_relatorio.dominio. */
    public function chave(): string;

    /** Rotulo em portugues, no vocabulario da escola. */
    public function rotulo(): string;

    public function descricao(): string;

    public function icone(): string;

    /** O modulo a que pertence: sem ele ligado, o dominio nao aparece. */
    public function modulo(): UnitEnum|string|null;

    /** A permissao exigida para ver e executar relatorios deste dominio. */
    public function permissao(): string;

    /** @return array<string, DimensaoDeRelatorio> */
    public function dimensoes(): array;

    /** @return array<string, MetricaDeRelatorio> */
    public function metricas(): array;

    /** @return array<string, RelacaoDeRelatorio> */
    public function relacoes(): array;

    /**
     * As metricas que podem entrar numa formula de coluna calculada: o
     * avaliador nunca aceita um nome fora desta lista.
     *
     * @return list<string>
     */
    public function camposCalculaveis(): array;

    /** @return array<string, ColunaDeData> */
    public function colunasDeData(): array;

    /**
     * As colunas do detalhe: nome real da coluna => rotulo em portugues,
     * reaproveitando os mapas de rotulo do modelo onde existam.
     *
     * @return array<string, string>
     */
    public function colunasDoDetalhe(): array;

    /** A consulta base, ja isolada pela instituicao do pedido. */
    public function consultaBase(string $tenantId): Builder;

    /**
     * As restricoes do construtor de filtros: a mesma lista serve o assistente
     * e o motor, com ->model() explicito em cada RelationshipConstraint, que
     * fora de uma tabela do Filament e obrigatorio.
     *
     * @return list<Constraint>
     */
    public function restricoes(): array;
}
