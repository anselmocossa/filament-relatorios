<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Assistente\Concerns;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Relatorios\Motor\DTO\ColunaDeData;
use Filament\Relatorios\Motor\ResolucaoDePeriodos;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;

/**
 * Passo 4, datas: o periodo, o De e o Ate quando o periodo e fixo ou
 * perguntado, e a coluna de data por dominio quando o dominio tem mais do
 * que uma.
 *
 * `datas.colunas` e um MAPA dominio => coluna, e nao uma coluna so, pela
 * mesma razao dos filtros: dominios diferentes tem datas diferentes (os
 * alunos tem entrada e nascimento; as matriculas tem criacao e confirmacao).
 */
trait ConstroiPassoDatas
{
    protected function passoDatas(): Step
    {
        return Step::make('Datas')
            ->icon('heroicon-o-calendar-days')
            ->schema([
                Radio::make('datas.periodo')
                    ->label('Período')
                    ->options(ResolucaoDePeriodos::opcoes())
                    ->default(ResolucaoDePeriodos::omissao())
                    ->live()
                    ->required(),

                Grid::make(2)
                    ->visible(fn (Get $get): bool => in_array($get('datas.periodo'), [
                        ResolucaoDePeriodos::INTERVALO_FIXO,
                        ResolucaoDePeriodos::PERGUNTAR,
                    ], true))
                    ->schema([
                        DatePicker::make('datas.de')
                            ->label('De')
                            ->native(false)
                            ->required(fn (Get $get): bool => $get('datas.periodo') === ResolucaoDePeriodos::INTERVALO_FIXO)
                            ->helperText(fn (Get $get): ?string => $get('datas.periodo') === ResolucaoDePeriodos::PERGUNTAR
                                ? 'Aqui é opcional: quem abrir o relatório pode escolher outro intervalo.'
                                : null),

                        DatePicker::make('datas.ate')
                            ->label('Até')
                            ->native(false)
                            ->required(fn (Get $get): bool => $get('datas.periodo') === ResolucaoDePeriodos::INTERVALO_FIXO)
                            ->afterOrEqual('datas.de'),
                    ]),

                Section::make('Coluna de data por tipo de dados')
                    ->collapsible()
                    // So aparece quando ha o que escolher: um dominio com mais
                    // do que uma coluna de data.
                    ->visible(fn (Get $get): bool => filled($get('datas.periodo'))
                        && $this->colunasDeDataPorDominio((array) ($get('blocos') ?? [])) !== [])
                    ->schema(fn (Get $get): array => $this->colunasDeDataPorDominio((array) ($get('blocos') ?? [])))
                    ->columns(2),
            ]);
    }

    /**
     * Uma lista por dominio que tenha MAIS do que uma coluna de data. Com uma
     * so, nem se pergunta.
     *
     * @param  array<int, array<string, mixed>>  $blocos
     * @return list<Select>
     */
    private function colunasDeDataPorDominio(array $blocos): array
    {
        return collect($this->dominiosUsados($blocos))
            ->map(function (string $chave): ?Select {
                $dominio = $this->dominioDe($chave);
                $colunas = $dominio?->colunasDeData() ?? [];

                if (count($colunas) <= 1) {
                    return null;
                }

                // Sem ->required(): o ->default() so se aplica na hidratacao
                // inicial, e quem nunca abrir esta lista ficava sem valor. A
                // gravacao aplica a mesma regra (a primeira coluna declarada)
                // na hora de gravar; o campo e so para quem quiser outra.
                return Select::make("datas.colunas.{$chave}")
                    ->label('Data de '.($dominio?->rotulo() ?? $chave))
                    ->options(collect($colunas)->mapWithKeys(fn (ColunaDeData $c): array => [$c->chave => $c->rotulo])->all())
                    ->default(array_key_first($colunas))
                    ->native(false);
            })
            ->filter()
            ->values()
            ->all();
    }
}
