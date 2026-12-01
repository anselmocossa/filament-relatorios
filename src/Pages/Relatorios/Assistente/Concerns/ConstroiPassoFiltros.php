<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Assistente\Concerns;

use Filament\QueryBuilder\Forms\Components\RuleBuilder;
use Filament\Relatorios\Motor\MotorDeConsulta;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;

/**
 * Passo 3, filtros: o construtor de regras do Filament com as restricoes
 * declaradas pelo dominio.
 *
 * Os filtros do relatorio sao UMA lista crua e achatada: nao ha forma de
 * guardar "regras do dominio X" e "do dominio Y" no mesmo campo sem partir
 * esse contrato. Por isso, com um dominio so, um construtor grava
 * directamente em `filtros_relatorio`; com dominios misturados,
 * `filtros_relatorio` fica vazio e mostra-se um construtor por dominio,
 * gravado em `filtros_por_dominio.{chave}`, que a gravacao copia para os
 * filtros de cada bloco desse dominio.
 */
trait ConstroiPassoFiltros
{
    protected function passoFiltros(): Step
    {
        return Step::make('Filtros')
            ->icon('heroicon-o-funnel')
            ->schema(function (Get $get): array {
                $dominios = $this->dominiosUsados((array) ($get('blocos') ?? []));

                if (count($dominios) <= 1) {
                    $dominio = $dominios === [] ? null : $this->dominioDe($dominios[0]);

                    $regras = [
                        RuleBuilder::make('filtros_relatorio')
                            ->label('Filtros do relatório')
                            ->constraints($dominio?->restricoes() ?? [])
                            ->maxRules(MotorDeConsulta::MAXIMO_DE_REGRAS)
                            ->maxNestingDepth(MotorDeConsulta::PROFUNDIDADE_MAXIMA)
                            ->live(debounce: 400)
                            ->helperText($dominio === null
                                ? 'Escolhe pelo menos um bloco com dados no passo anterior para poder filtrar.'
                                : 'Corta todos os blocos (dados: «'.$dominio->rotulo().'»). Para cortar só um bloco, a regra fica nesse bloco, em Filtro deste bloco.'),
                    ];
                } else {
                    $regras = collect($dominios)
                        ->map(function (string $chave): Section {
                            $dominio = $this->dominioDe($chave);

                            return Section::make($dominio?->rotulo() ?? $chave)
                                ->description('Filtros só para os blocos destes dados: o relatório mistura dados diferentes.')
                                ->collapsible()
                                ->schema([
                                    RuleBuilder::make("filtros_por_dominio.{$chave}")
                                        ->hiddenLabel()
                                        ->constraints($dominio?->restricoes() ?? [])
                                        ->maxRules(MotorDeConsulta::MAXIMO_DE_REGRAS)
                                        ->maxNestingDepth(MotorDeConsulta::PROFUNDIDADE_MAXIMA)
                                        ->live(debounce: 400),
                                ]);
                        })
                        ->values()
                        ->all();
                }

                return [
                    ...$regras,
                    Section::make('Pré-visualização')
                        ->description('A tabela com as regras de cima já aplicadas.')
                        ->columnSpanFull()
                        ->schema($this->grelhasDaPreVisualizacao($get)),
                ];
            });
    }
}
