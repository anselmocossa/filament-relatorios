<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Filament\QueryBuilder\Forms\Components\RuleBuilder;
use Filament\QueryBuilder\Models\Scopes\QueryBuilderScope;
use Filament\Relatorios\Motor\DTO\DimensaoDeRelatorio;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Motor\DTO\PedidoDeConsulta;
use Filament\Relatorios\Motor\DTO\PedidoDePeriodo;
use Filament\Relatorios\Motor\Excepcoes\ConsultaInvalida;
use Filament\Relatorios\Motor\Excepcoes\PeriodoPorResponder;
use Filament\Relatorios\Sql\Dialecto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * O motor de agregacao do centro de relatorios: dimensao, metrica e conta so
 * por CHAVE DECLARADA no dominio, nunca texto vindo do pedido; filtros em
 * cascata (relatorio e depois bloco) pelo QueryBuilderScope; periodo resolvido
 * em UTC.
 *
 * Nunca SQL cru vindo de quem usa: os unicos fragmentos que vao a selectRaw()
 * e groupByRaw() sao as cadeias de ->coluna e ->expressaoDaConsulta() das DTOs
 * do dominio, escritas por quem programa o dominio. As chaves do pedido so
 * servem para procurar no array declarado; se nao existirem, o motor lanca em
 * vez de as usar.
 *
 * Uma dimensao que agrupa por chave estrangeira resolve o rotulo por
 * SUBCONSULTA CORRELACIONADA no SELECT: nunca um JOIN na consulta base (um
 * dominio le um modelo so) nem um ciclo PHP linha a linha (seria N+1). O
 * GROUP BY fica sempre pela chave crua, para nao fundir duas entidades com o
 * mesmo nome.
 */
final class MotorDeConsulta
{
    /** Tecto da arvore de filtros: uma arvore corrompida nunca chega ao scope. */
    public const MAXIMO_DE_REGRAS = 100;

    public const PROFUNDIDADE_MAXIMA = 10;

    public function __construct(
        private readonly AvaliadorDeFormulas $formulas,
        private readonly ResolucaoDePeriodos $periodos,
    ) {}

    /** @return list<array<string, mixed>> */
    public function correr(DefinicaoDeDominio $dominio, string $tenantId, PedidoDeConsulta $pedido): array
    {
        $dimensoes = $dominio->dimensoes();
        $metricas = $dominio->metricas();

        if ($pedido->dimensao !== null && ! isset($dimensoes[$pedido->dimensao])) {
            throw ConsultaInvalida::dimensaoDesconhecida($pedido->dimensao);
        }

        $this->exigirMetricasValidas($metricas, $pedido);

        // Todas as formulas validadas antes de tocar na consulta: ela nunca corre com uma formula ma.
        foreach ($pedido->colunasCalculadas as $coluna) {
            $this->formulas->validar($coluna->formula, $dominio->camposCalculaveis());
        }

        $consulta = $dominio->consultaBase($tenantId);

        $this->aplicarFiltrosEmCascata($dominio, $consulta, $pedido);

        if ($pedido->periodo !== null) {
            $this->aplicarPeriodo($dominio, $consulta, $pedido->periodo);
        }

        $this->aplicarSeleccao($dimensoes, $metricas, $consulta, $pedido, $tenantId);

        // getAttributes(), nunca (array) $linha: a consulta base e um Builder
        // do Eloquent e get() devolve modelos. getAttributes() devolve
        // exactamente os alias pedidos em selectRaw(), sem passar pelos casts
        // do modelo, que so conhecem nomes de coluna reais.
        $linhas = $consulta->get()
            ->map(fn (Model $linha): array => $this->converterMetricas($pedido, $linha->getAttributes()))
            ->all();

        $linhas = $this->aplicarRotulosDosValores($linhas, $dimensoes, $pedido->dimensao, 'dimensao');
        $linhas = $this->aplicarRotulosDosValores($linhas, $dimensoes, $pedido->grupo, 'grupo');

        if ($pedido->colunasCalculadas === []) {
            return $linhas;
        }

        return array_map(fn (array $linha): array => $this->juntarColunasCalculadas($linha, $pedido), $linhas);
    }

    /** @return iterable<array<string, mixed>> */
    public function linhasDoDetalhe(DefinicaoDeDominio $dominio, string $tenantId, PedidoDeConsulta $pedido, array $colunas): iterable
    {
        $colunas = array_intersect($colunas, array_keys($dominio->colunasDoDetalhe()));
        if ($colunas === []) {
            return;
        }

        $consulta = $dominio->consultaBase($tenantId);
        $this->aplicarFiltrosEmCascata($dominio, $consulta, $pedido);
        if ($pedido->periodo !== null) {
            $this->aplicarPeriodo($dominio, $consulta, $pedido->periodo);
        }

        $directas = array_values(array_filter($colunas, fn (string $chave): bool => ! str_contains($chave, '.')));
        $relacoes = array_values(array_unique(array_map(
            fn (string $chave): string => substr($chave, 0, strrpos($chave, '.')),
            array_diff($colunas, $directas),
        )));
        if ($relacoes !== []) {
            $consulta->with($relacoes);
        } else {
            $consulta->select(array_unique([...$directas, $consulta->getModel()->getKeyName()]));
        }

        foreach ($consulta->lazyById(500) as $modelo) {
            $linha = [];
            foreach ($colunas as $chave) {
                $valor = data_get($modelo, $chave);
                $linha[$chave] = match (true) {
                    $valor instanceof \BackedEnum => $valor->value,
                    $valor instanceof \DateTimeInterface => $valor->format('Y-m-d'),
                    default => $valor,
                };
            }

            yield $linha;
        }
    }

    /** @param  array<string, MetricaDeRelatorio>  $metricas */
    private function exigirMetricasValidas(array $metricas, PedidoDeConsulta $pedido): void
    {
        $vistas = [];

        foreach ($pedido->metricas as $escolha) {
            if (isset($vistas[$escolha->chaveDeSaida()])) {
                throw ConsultaInvalida::metricaRepetida($escolha->metrica);
            }

            $vistas[$escolha->chaveDeSaida()] = true;

            $metrica = $metricas[$escolha->metrica] ?? null;

            if ($metrica === null) {
                throw ConsultaInvalida::metricaDesconhecida($escolha->metrica);
            }

            if (! $metrica->permite($escolha->agregacao)) {
                throw ConsultaInvalida::contaNaoPermitida($escolha->metrica, $escolha->agregacao);
            }
        }
    }

    private function aplicarFiltrosEmCascata(DefinicaoDeDominio $dominio, Builder $consulta, PedidoDeConsulta $pedido): void
    {
        foreach ([$pedido->filtrosDoRelatorio, $pedido->filtrosDoBloco] as $regras) {
            if ($regras === []) {
                continue;
            }

            $this->exigirRegrasDentroDoTecto($regras);

            QueryBuilderScope::make(rules: $regras, constraints: $dominio->restricoes())($consulta);
        }
    }

    /**
     * Conta as regras e mede a profundidade da arvore ANTES de a entregar ao
     * scope: e o mesmo calculo que o Filament faz na sua Filter, repetido aqui
     * porque o motor nunca passa por ela.
     *
     * @param  list<array{type: string, data: array<string, mixed>}>  $regras
     */
    private function exigirRegrasDentroDoTecto(array $regras): void
    {
        $quantas = 0;

        if ($this->passaDoTecto($regras, profundidade: 1, quantas: $quantas)) {
            throw new ConsultaInvalida('A árvore de filtros passa do limite de regras ou de profundidade.');
        }
    }

    /** @param  list<array{type: string, data: array<string, mixed>}>  $regras */
    private function passaDoTecto(array $regras, int $profundidade, int &$quantas): bool
    {
        if ($profundidade > self::PROFUNDIDADE_MAXIMA) {
            return true;
        }

        foreach ($regras as $regra) {
            if (! is_array($regra)) {
                continue;
            }

            if (($regra['type'] ?? null) === RuleBuilder::OR_BLOCK_NAME) {
                foreach ($regra['data'][RuleBuilder::OR_BLOCK_GROUPS_REPEATER_NAME] ?? [] as $grupo) {
                    if ($this->passaDoTecto($grupo['rules'] ?? [], $profundidade + 1, $quantas)) {
                        return true;
                    }
                }

                continue;
            }

            $quantas++;

            if ($quantas > self::MAXIMO_DE_REGRAS) {
                return true;
            }
        }

        return false;
    }

    private function aplicarPeriodo(DefinicaoDeDominio $dominio, Builder $consulta, PedidoDePeriodo $periodo): void
    {
        $coluna = $dominio->colunasDeData()[$periodo->colunaDeData] ?? null;

        if ($coluna === null) {
            throw ConsultaInvalida::colunaDeDataDesconhecida($periodo->colunaDeData);
        }

        $intervalo = $this->periodos->resolver($periodo->periodo, $periodo->de, $periodo->ate);

        if ($intervalo === null) {
            throw new PeriodoPorResponder('Este relatório pede um intervalo de datas antes de correr.');
        }

        $consulta->whereBetween($coluna->coluna, $intervalo);
    }

    /**
     * @param  array<string, DimensaoDeRelatorio>  $dimensoes
     * @param  array<string, MetricaDeRelatorio>  $metricas
     */
    private function aplicarSeleccao(array $dimensoes, array $metricas, Builder $consulta, PedidoDeConsulta $pedido, string $tenantId): void
    {
        $selects = [];
        $ligacoes = [];
        $dimensao = $pedido->dimensao !== null ? $dimensoes[$pedido->dimensao] : null;

        if ($dimensao !== null) {
            [$selectsDaDimensao, $ligacoesDaDimensao] = $this->selectsDaDimensao($dimensao, $consulta, $tenantId);
            array_push($selects, ...$selectsDaDimensao);
            array_push($ligacoes, ...$ligacoesDaDimensao);
        }

        $grupo = $pedido->grupo !== null ? ($dimensoes[$pedido->grupo] ?? null) : null;

        if ($grupo !== null) {
            [$selectsDoGrupo, $ligacoesDoGrupo] = $this->selectsDaDimensao($grupo, $consulta, $tenantId, 'grupo');
            array_push($selects, ...$selectsDoGrupo);
            array_push($ligacoes, ...$ligacoesDoGrupo);
        }

        foreach ($pedido->metricas as $escolha) {
            $colunaDaMetrica = $metricas[$escolha->metrica]->coluna;
            $expressao = $pedido->agregar
                ? self::sqlDaConta($escolha->agregacao, $colunaDaMetrica)
                : $colunaDaMetrica;

            $selects[] = $expressao.' as '.$escolha->chaveDeSaida();
        }

        $consulta->selectRaw(implode(', ', $selects), $ligacoes);

        if (! $pedido->agregar || $dimensao === null) {
            return;
        }

        $this->agrupar($consulta, $dimensao);

        if ($grupo !== null) {
            $this->agrupar($consulta, $grupo);
        }
    }

    private function agrupar(Builder $consulta, DimensaoDeRelatorio $dimensao): void
    {
        if ($dimensao->expressaoDoSelect !== null) {
            $consulta->groupByRaw($dimensao->expressaoDoSelect);

            return;
        }

        $consulta->groupBy($dimensao->coluna);
    }

    /**
     * Os fragmentos de SELECT da dimensao, e as ligacoes pela ordem em que os
     * '?' aparecem no SQL final.
     *
     * Dimensao simples: um so `coluna as dimensao`.
     *
     * Dimensao com relacao: dois fragmentos. `dimensao` e um COALESCE da
     * subconsulta correlacionada, que nunca entra no FROM da consulta base; e
     * `dimensao_id` e a chave crua tal e qual, para o detalhe continuar a
     * filtrar por id depois de `dimensao` deixar de o ser.
     *
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function selectsDaDimensao(DimensaoDeRelatorio $dimensao, Builder $consulta, string $tenantId, string $alias = 'dimensao'): array
    {
        if ($dimensao->rotuloDeRelacao === null) {
            return [["{$dimensao->expressaoDaConsulta()} as {$alias}"], []];
        }

        $relacao = $dimensao->rotuloDeRelacao;
        $tabelaBase = $consulta->getModel()->getTable();
        $colunaBase = "{$tabelaBase}.{$dimensao->coluna}";

        $ligacoes = [];
        $clausulaDaEscola = '';

        if ($relacao->porInstituicao) {
            $clausulaDaEscola = " AND {$relacao->tabela}.tenant_id = ?";
            $ligacoes[] = $tenantId;
        }

        $subconsulta = Dialecto::umValor(
            $relacao->expressaoDoRotulo,
            $relacao->tabela,
            "{$relacao->tabela}.{$relacao->chaveDoDono} = {$colunaBase}{$clausulaDaEscola}",
            Dialecto::driver($consulta->getConnection()->getName()),
        );

        $ligacoes[] = $relacao->rotuloVazio;

        return [
            [
                "COALESCE({$subconsulta}, ?) as {$alias}",
                "{$colunaBase} as {$alias}_id",
            ],
            $ligacoes,
        ];
    }

    private static function sqlDaConta(string $agregacao, string $coluna): string
    {
        return match ($agregacao) {
            MetricaDeRelatorio::SOMA => "SUM({$coluna})",
            MetricaDeRelatorio::MEDIA => Dialecto::media($coluna),
            MetricaDeRelatorio::CONTAR => "COUNT({$coluna})",
            MetricaDeRelatorio::MINIMO => "MIN({$coluna})",
            MetricaDeRelatorio::MAXIMO => "MAX({$coluna})",
            default => throw ConsultaInvalida::contaDesconhecida($agregacao),
        };
    }

    /**
     * @param  array<string, mixed>  $linha
     * @return array<string, mixed>
     */
    private function converterMetricas(PedidoDeConsulta $pedido, array $linha): array
    {
        foreach ($pedido->metricas as $escolha) {
            $chave = $escolha->chaveDeSaida();
            if (isset($linha[$chave])) {
                $linha[$chave] = (float) $linha[$chave];
            }
        }

        return $linha;
    }

    /**
     * Dimensoes com codigos (sexo, estado): o GROUP BY ficou na coluna crua;
     * aqui `dimensao` passa a rotulo e `dimensao_id` guarda o codigo para o
     * detalhe. Sem CASE em SQL.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @param  array<string, DimensaoDeRelatorio>  $dimensoes
     * @return list<array<string, mixed>>
     */
    private function aplicarRotulosDosValores(array $linhas, array $dimensoes, ?string $chave, string $alias): array
    {
        if ($chave === null) {
            return $linhas;
        }

        $dimensao = $dimensoes[$chave] ?? null;

        if ($dimensao === null || ! $dimensao->temRotulosDeValores()) {
            return $linhas;
        }

        return array_map(function (array $linha) use ($dimensao, $alias): array {
            $codigo = $linha[$alias] ?? null;
            $linha[$alias.'_id'] = $codigo;
            $linha[$alias] = $dimensao->rotuloDe($codigo);

            return $linha;
        }, $linhas);
    }

    /**
     * @param  array<string, mixed>  $linha
     * @return array<string, mixed>
     */
    private function juntarColunasCalculadas(array $linha, PedidoDeConsulta $pedido): array
    {
        foreach ($pedido->colunasCalculadas as $coluna) {
            $linha[$coluna->chave] = $this->formulas->avaliar($coluna->formula, $linha);
        }

        return $linha;
    }
}
