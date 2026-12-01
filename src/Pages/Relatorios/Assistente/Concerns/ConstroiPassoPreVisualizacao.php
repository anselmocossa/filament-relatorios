<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Assistente\Concerns;

use Filament\Relatorios\Enums\TipoBlocoRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Pages\Relatorios\Concerns\CalculaGrelhaDeBlocos;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;

/**
 * Passo 6, pre-visualizacao: o relatorio INTEIRO, com todos os blocos
 * configurados ate aqui, desenhado com dados reais. Aqui os campos do
 * relatorio ja estao na RAIZ do $get, porque este passo nao vive dentro do
 * repetidor dos blocos.
 */
trait ConstroiPassoPreVisualizacao
{
    use CalculaGrelhaDeBlocos;

    protected function passoPreVisualizacao(): Step
    {
        return Step::make('Pré-visualização')
            ->icon('heroicon-o-presentation-chart-line')
            ->schema(fn (Get $get): array => $this->grelhasDaPreVisualizacao($get));
    }

    /** @return list<Grid> */
    protected function grelhasDaPreVisualizacao(Get $get): array
    {
        $blocos = (array) ($get('blocos') ?? []);
        $dominios = $this->dominiosUsados($blocos);
        $misturados = count($dominios) > 1;

        $raiz = [
            'filtros_relatorio' => $get('filtros_relatorio'),
            'filtros_por_dominio' => $get('filtros_por_dominio'),
            'datas' => $get('datas'),
        ];

        // So os blocos que de facto vao desenhar entram na conta da grelha:
        // um bloco sem tipo ou sem dados nao ocupa posicao nenhuma.
        $desenhaveis = collect($blocos)
            ->values()
            ->filter(fn (array $bloco): bool => filled($bloco['tipo'] ?? null)
                && ($bloco['tipo'] === TipoBlocoRelatorio::Texto->value || filled($bloco['dominio'] ?? null)))
            ->values();

        if ($get('tipo') === TipoRelatorio::Historia->value) {
            $componentes = $desenhaveis
                ->map(fn (array $bloco, int $indice) => $this->componenteDaPreVisualizacao($bloco, $indice, $raiz, $misturados, linhaInteira: true))
                ->values()
                ->all();

            return [Grid::make(1)->schema($componentes)];
        }

        $disposicao = static::disposicaoDosBlocos(
            $desenhaveis->map(fn (array $b): bool => $b['tipo'] === TipoBlocoRelatorio::Numero->value)->all(),
            $desenhaveis->map(fn (array $b): bool => in_array($b['tipo'], [TipoBlocoRelatorio::Tabela->value, TipoBlocoRelatorio::Texto->value], true))->all(),
        );

        $grelhas = [];

        if ($disposicao['numerosOrdem'] !== []) {
            $componentes = collect($disposicao['numerosOrdem'])
                ->map(fn (int $indice) => $this->componenteDaPreVisualizacao($desenhaveis[$indice], $indice, $raiz, $misturados, linhaInteira: false))
                ->values()
                ->all();

            $grelhas[] = Grid::make($disposicao['colunasDosNumeros'])->schema($componentes);
        }

        if ($disposicao['restoOrdem'] !== []) {
            $componentes = collect($disposicao['restoOrdem'])
                ->map(fn (int $indice) => $this->componenteDaPreVisualizacao($desenhaveis[$indice], $indice, $raiz, $misturados, $disposicao['restoLarguras'][$indice] === 2))
                ->values()
                ->all();

            $grelhas[] = Grid::make(2)->schema($componentes);
        }

        return $grelhas;
    }

    /**
     * @param  array<string, mixed>  $bloco
     * @param  array<string, mixed>  $raiz
     */
    private function componenteDaPreVisualizacao(array $bloco, int $indice, array $raiz, bool $misturados, bool $linhaInteira): Section|Livewire
    {
        if ($bloco['tipo'] === TipoBlocoRelatorio::Texto->value) {
            $seccao = Section::make($bloco['titulo'] ?? 'Texto')
                ->icon('heroicon-o-document-text')
                ->schema([Text::make((string) ($bloco['corpo'] ?? 'sem dados'))]);

            return $linhaInteira ? $seccao->columnSpanFull() : $seccao->columnSpan(1);
        }

        $configuracao = $this->configuracaoDoBloco($bloco, $raiz, $misturados);

        $widget = Livewire::make($this->widgetDoTipo($bloco['tipo']), ['configuracao' => $configuracao])
            ->key('previsualizar-passo6-'.$indice.'-'.md5((string) json_encode($configuracao)));

        return $linhaInteira ? $widget->columnSpanFull() : $widget->columnSpan(1);
    }
}
