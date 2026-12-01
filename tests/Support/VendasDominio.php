<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests\Support;

use Filament\QueryBuilder\Constraints\NumberConstraint;
use Filament\QueryBuilder\Constraints\TextConstraint;
use Filament\Relatorios\Motor\DefinicaoDeDominio;
use Filament\Relatorios\Motor\DTO\ColunaDeData;
use Filament\Relatorios\Motor\DTO\DimensaoDeRelatorio;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Sql\Dialecto;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** A fonte de teste: vendas de uma loja, sem nada de escolas. */
final class VendasDominio implements DefinicaoDeDominio
{
    public function chave(): string
    {
        return 'vendas';
    }

    public function rotulo(): string
    {
        return 'Vendas';
    }

    public function descricao(): string
    {
        return 'Vendas por loja e por mes.';
    }

    public function icone(): string
    {
        return 'heroicon-o-banknotes';
    }

    public function modulo(): UnitEnum|string|null
    {
        return 'vendas';
    }

    public function permissao(): string
    {
        return 'ViewAny:Venda';
    }

    public function dimensoes(): array
    {
        return collect([
            new DimensaoDeRelatorio('loja', 'Loja', 'loja'),
            new DimensaoDeRelatorio('mes', 'Mes', 'vendida_em', DimensaoDeRelatorio::TEMPORAL, Dialecto::truncarData('month', 'vendida_em')),
        ])->keyBy('chave')->all();
    }

    public function metricas(): array
    {
        return collect([
            new MetricaDeRelatorio('vendas', 'Vendas', 'id', [MetricaDeRelatorio::CONTAR]),
            new MetricaDeRelatorio('valor', 'Valor', 'valor'),
            new MetricaDeRelatorio('quantidade', 'Quantidade', 'quantidade', [...MetricaDeRelatorio::TODAS, MetricaDeRelatorio::APROVACAO]),
        ])->keyBy('chave')->all();
    }

    public function relacoes(): array
    {
        return [];
    }

    public function camposCalculaveis(): array
    {
        return array_keys($this->metricas());
    }

    public function colunasDeData(): array
    {
        return collect([new ColunaDeData('venda', 'Data da venda', 'vendida_em')])->keyBy('chave')->all();
    }

    public function colunasDoDetalhe(): array
    {
        return ['loja' => 'Loja', 'valor' => 'Valor', 'quantidade' => 'Quantidade', 'vendida_em' => 'Vendida em'];
    }

    public function consultaBase(string $tenantId): Builder
    {
        return Venda::query()->where('tenant_id', $tenantId);
    }

    public function restricoes(): array
    {
        return [
            TextConstraint::make('loja')->label('Loja'),
            NumberConstraint::make('valor')->label('Valor'),
        ];
    }
}
