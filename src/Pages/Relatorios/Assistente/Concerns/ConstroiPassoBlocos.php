<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Assistente\Concerns;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\CodeEditor\Enums\Language;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Relatorios\Compat\ArvoreDeRegras;
use Filament\Relatorios\Enums\TipoBlocoRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Motor\AgregadosDoBloco;
use Filament\Relatorios\Motor\AvaliadorDeFormulas;
use Filament\Relatorios\Motor\ColunasPorLinha;
use Filament\Relatorios\Motor\ConsultaDoGrafico;
use Filament\Relatorios\Motor\DTO\DimensaoDeRelatorio;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Motor\Excepcoes\ConsultaInvalida;
use Filament\Relatorios\Motor\Excepcoes\FormulaInsegura;
use Filament\Relatorios\Motor\FonteDeLinhas;
use Filament\Relatorios\Motor\FontePronta;
use Filament\Relatorios\Motor\MedidasDosGraficos;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Passo 2, blocos: o construtor. Um repetidor ordenavel, cada item com a sua
 * pre-visualizacao viva.
 *
 * Os tipos simples (Tabela e Grafico, escolhidos no passo 1) ja nascem com um
 * bloco unico e escondem o repetidor multiplo. Em vez de duas arvores de
 * esquema a correr em paralelo, que obrigavam a repetir toda a logica dos
 * $get e $set relativos, usa-se SEMPRE o mesmo repetidor, travado a um item e
 * com o tipo de cada item escondido e forcado ao tipo do relatorio.
 */
trait ConstroiPassoBlocos
{
    protected function passoBlocos(): Step
    {
        return Step::make('Blocos')
            ->icon('heroicon-o-squares-2x2')
            ->schema([
                Repeater::make('blocos')
                    ->hiddenLabel()
                    ->live()
                    ->schema($this->esquemaDoBloco())
                    ->default(fn (Get $get): array => $this->eTipoSimples($get('tipo'))
                        ? [['tipo' => $this->tipoDeBlocoDoRelatorio($get('tipo'))]]
                        : [])
                    // Sem ->minItems(1) de proposito: "pelo menos um bloco" so
                    // se exige a PUBLICAR, nunca a gravar rascunho, para nao
                    // se perder trabalho. A verificacao vive na gravacao.
                    ->maxItems(fn (Get $get): ?int => $this->eTipoSimples($get('tipo')) ? 1 : null)
                    ->addable(fn (Get $get): bool => ! $this->eTipoSimples($get('tipo')))
                    ->deletable(fn (Get $get): bool => ! $this->eTipoSimples($get('tipo')))
                    ->reorderable(fn (Get $get): bool => ! $this->eTipoSimples($get('tipo')))
                    ->addActionLabel('Adicionar bloco')
                    ->itemLabel(function (array $state): string {
                        $tipo = $state['tipo'] ?? $this->tipoDeBlocoDoRelatorio($this->data['tipo'] ?? null);
                        $titulo = filled($state['titulo'] ?? null)
                            ? $state['titulo']
                            : (TipoBlocoRelatorio::tryFrom($tipo ?? '')?->getLabel() ?? 'Novo bloco');
                        $fonte = $this->dominioDe($state['dominio'] ?? null)?->rotulo();

                        return $fonte === null ? $titulo : $titulo.' · '.$fonte;
                    })
                    ->collapsible()
                    ->cloneable(),
            ]);
    }

    /**
     * Tabela e Gráfico continuam com um bloco. Se já havia dados, o tipo muda
     * e a tabela, a categoria e a medida ficam. Um painel não se mexe.
     */
    private function aplicarTipoDoRelatorioAosBlocos(Get $get, Set $set, ?string $tipoRelatorio): void
    {
        $tipoDoBloco = $this->tipoDeBlocoDoRelatorio($tipoRelatorio);

        if ($tipoDoBloco === null) {
            return;
        }

        $blocos = $get('blocos');
        $blocos = is_array($blocos) ? array_values($blocos) : [];
        $primeiro = is_array($blocos[0] ?? null) ? $blocos[0] : [];

        if ($tipoDoBloco === TipoBlocoRelatorio::Grafico->value) {
            $set('blocos', [$this->graficoAPartirDoBloco($primeiro)]);
        } else {
            $primeiro['tipo'] = $tipoDoBloco;
            $set('blocos', [$primeiro]);
        }

        $this->preencherOsCamposDosBlocos();
    }

    /**
     * Um bloco posto com $set nao passa pela hidratacao do Repeater: os
     * campos que faltam no estado nao existem para o Livewire e, no browser,
     * nao se ligam (Entangle Error). A fonte escolhida nunca chegava ao
     * servidor e a categoria ficava bloqueada. Preenche cada bloco como o
     * "Adicionar bloco" faz: o que ja tem fica, o que falta nasce a null.
     */
    private function preencherOsCamposDosBlocos(): void
    {
        $repetidor = $this->form->getComponent('blocos', withHidden: true);

        if (! $repetidor instanceof Repeater) {
            return;
        }

        foreach ((array) $repetidor->getRawState() as $chave => $bloco) {
            $repetidor->getChildSchema($chave)?->fill(is_array($bloco) ? $bloco : []);
        }
    }

    /**
     * @param  array<string, mixed>  $bloco
     * @return array<string, mixed>
     */
    private function graficoAPartirDoBloco(array $bloco): array
    {
        $dimensoes = array_values(array_filter((array) ($bloco['dimensoes'] ?? [])));
        $colunas = array_values(array_filter((array) ($bloco['colunas'] ?? [])));
        $dominio = isset($bloco['dominio']) ? (string) $bloco['dominio'] : null;
        $metrica = filled($bloco['metrica'] ?? null) ? (string) $bloco['metrica'] : ($colunas[0] ?? null);

        $bloco['tipo'] = TipoBlocoRelatorio::Grafico->value;
        $bloco['feitio'] = filled($bloco['feitio'] ?? null) ? $bloco['feitio'] : 'coluna';
        $bloco['dimensao'] = filled($bloco['dimensao'] ?? null) ? $bloco['dimensao'] : ($dimensoes[0] ?? null);
        $bloco['metrica'] = $metrica;
        $bloco['tipo_de_grafico'] = match ($bloco['feitio']) {
            'barra', 'coluna' => 'barras',
            'misto' => 'misto',
            'linha' => 'linha',
            'queijo', 'donut' => 'donut',
            default => 'barras',
        };
        $bloco['orientacao_das_barras'] = $bloco['feitio'] === 'barra' ? 'horizontal' : 'vertical';

        $definido = $this->dominioDe($dominio);
        $permitidas = $definido === null
            ? []
            : array_keys(($definido->metricas()[(string) $metrica] ?? null)?->opcoesDeAgregacao() ?? []);
        if (filled($metrica) && ! in_array($bloco['conta'] ?? null, $permitidas, true)) {
            $bloco['conta'] = $this->contaPorOmissaoDe($dominio, (string) $metrica);
        }

        return $bloco;
    }

    private function eTipoSimples(mixed $tipoRelatorio): bool
    {
        return in_array($tipoRelatorio, [TipoRelatorio::Tabela->value, TipoRelatorio::Grafico->value], true);
    }

    private function tipoDeBlocoDoRelatorio(mixed $tipoRelatorio): ?string
    {
        return match ($tipoRelatorio) {
            TipoRelatorio::Tabela->value => TipoBlocoRelatorio::Tabela->value,
            TipoRelatorio::Grafico->value => TipoBlocoRelatorio::Grafico->value,
            default => null,
        };
    }

    /**
     * As colunas do detalhe e a coluna de data de um dominio so EXISTEM no
     * esquema a partir do momento em que o dominio aparece nos blocos: os
     * campos nascem de um ->schema(Closure) que le os dominios usados. Quando
     * um dominio passa a ser usado DEPOIS do mount(), o ->default() desses
     * campos nunca chega a aplicar-se, porque a hidratacao so corre uma vez,
     * antes de o campo existir; e quando o assistente visita o passo mais
     * tarde, encontra a chave ausente e grava null, nunca o default.
     *
     * Por isso semeia-se aqui, no momento em que o dominio do bloco muda, que
     * e o unico ponto por onde um dominio passa a ser novo para a sessao, e
     * so quando a chave ainda nao existe no estado BRUTO. Nao se usa $get
     * para esta verificacao: o Get resolve pelo componente quando ja existe um
     * para o caminho e devolve [] para um campo de array sem estado, nunca
     * null, o que esconderia sempre a ausencia que isto deteta.
     */
    private function semearOQueONovoDominioPrecisa(Set $set, ?string $chave): void
    {
        if (blank($chave)) {
            return;
        }

        $dominio = $this->dominioDe($chave);

        if ($dominio === null) {
            return;
        }

        if (! Arr::has($this->data, 'detalhe_por_dominio.'.$chave)) {
            $set('../../detalhe_por_dominio.'.$chave, array_slice(array_keys($dominio->colunasDoDetalhe()), 0, 4));
        }

        $colunasDeData = $dominio->colunasDeData();

        if (count($colunasDeData) > 1 && ! Arr::has($this->data, 'datas.colunas.'.$chave)) {
            $set('../../datas.colunas.'.$chave, array_key_first($colunasDeData));
        }
    }

    /** @return array<int, Component|Field> */
    private function esquemaDoBloco(): array
    {
        $campos = [
            $this->campoTipoDoBloco(),

            TextInput::make('titulo')
                ->label(fn (Get $get): string => $get('tipo') === TipoBlocoRelatorio::Grafico->value ? 'Nome do gráfico' : 'Título do bloco')
                ->maxLength(120)
                ->live(onBlur: true),

            $this->painelFonteEColunas(),

            Select::make('dominio')
                ->label(fn (Get $get): string => $get('tipo') === TipoBlocoRelatorio::Grafico->value ? 'Tabela' : 'Fonte de dados')
                ->placeholder(fn (Get $get): ?string => $get('tipo') === TipoBlocoRelatorio::Grafico->value ? 'Escolher tabela' : null)
                ->searchable()
                ->options(fn (Get $get): array => $this->opcoesDeDominioAgrupadas($get('dominio')))
                ->native(false)
                ->live()
                ->visible(fn (Get $get): bool => $get('tipo') !== TipoBlocoRelatorio::Texto->value && ! $this->usaPainelDeCampos($get))
                ->dehydratedWhenHidden(fn (Get $get): bool => $this->usaPainelDeCampos($get))
                ->required(fn (Get $get): bool => $get('tipo') !== TipoBlocoRelatorio::Texto->value)
                ->helperText(fn (Get $get): string => $this->dominioDe($get('dominio'))?->descricao() ?? 'Escolhe o assunto desta tabela ou gráfico.')
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    $set('dimensao', null);
                    $set('dimensoes', []);
                    $set('metrica', null);
                    $set('metrica_secundaria', null);
                    $set('conta_secundaria', null);
                    $set('serie_por', null);
                    $set('consulta_grafico', null);
                    $set('rotulo_da_medida', null);
                    $set('rotulo_da_segunda_medida', null);
                    $set('conta', null);
                    $set('colunas', []);
                    $set('campos_de_linha', []);
                    $set('calculos_por_linha', []);
                    $set('colunas_de_nomes', []);
                    $set('filtros_do_bloco', []);
                    $set('ordem_das_colunas', []);
                    $set('rotulos_das_colunas', []);
                    $set('reordenacao_de_colunas', []);
                    $set('colunas_calculadas', []);
                    $set('ordenar_por', null);
                    $set('ordens', []);
                    $set('agregados', []);
                    $set('ranking', false);
                    $set('lugar_dentro_de', null);
                    $set('sentido', 'desc');

                    $set('so_as_minhas', false);

                    foreach (['ano', 'classe', 'turma', 'professor', 'disciplina', 'periodo'] as $filtro) {
                        $set('restringir_'.$filtro, null);
                    }

                    $this->semearOQueONovoDominioPrecisa($set, $state);
                }),

            $this->consultaDoGrafico(),

            Hidden::make('consulta_grafico'),

            CheckboxList::make('dimensoes')
                ->label('Uma linha por')
                ->options(fn (Get $get): array => $this->opcoesDeDimensao((string) $get('dominio')))
                ->searchable()
                ->bulkToggleable()
                ->columns(2)
                ->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => $this->actualizarColunasApresentadas($get, $set))
                ->helperText(fn (Get $get): string => $this->ajudaDasLinhas((string) $get('dominio')))
                ->hidden()
                ->dehydratedWhenHidden(fn (Get $get): bool => $this->usaPainelDeCampos($get))
                ->required(fn (Get $get): bool => $this->eTabelaDeLinhas($get) && blank($get('campos_de_linha')) && blank($get('agregados'))),

            CheckboxList::make('colunas')
                ->label('Medidas a mostrar')
                ->options(fn (Get $get): array => $this->opcoesDeMetrica((string) $get('dominio')))
                ->searchable()
                ->bulkToggleable()
                ->columns(2)
                ->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => $this->actualizarColunasApresentadas($get, $set))
                ->hidden()
                ->dehydratedWhenHidden(fn (Get $get): bool => $this->usaPainelDeCampos($get))
                ->required(fn (Get $get): bool => $this->usaPainelDeCampos($get) && ! $this->eTabelaDeLinhas($get) && blank($get('agregados')) && blank($get('campos_de_linha'))),

            Hidden::make('colunas_de_nomes')->default([]),
            Hidden::make('campos_de_linha')->default([]),
            Hidden::make('sentido'),

            Hidden::make('restringir_ano'),
            Hidden::make('restringir_classe'),
            Hidden::make('restringir_turma'),
            Hidden::make('restringir_disciplina'),
            Hidden::make('restringir_professor'),
            Hidden::make('restringir_periodo'),

            $this->calculosPorLinha(),

            Hidden::make('filtros_do_bloco')->default([]),
            $this->filtrosAvancadosDoEditor(),

            Section::make('Colunas calculadas')
                ->description(fn (Get $get): string => $this->ajudaDasFormulas((string) $get('dominio')))
                ->collapsible()
                ->collapsed()
                ->visible(fn (Get $get): bool => $get('tipo') === TipoBlocoRelatorio::Tabela->value && ! $this->eBlocoDeRanking($get) && blank($get('campos_de_linha')))
                ->schema([$this->repetidorDeColunasCalculadas()]),

            Section::make('Definir agregados')
                ->description('Escolhe a coluna e a função de cada agregado.')
                ->visible(fn (Get $get): bool => $this->eTabelaConfiguravel($get) && blank($get('campos_de_linha')))
                ->headerActions([
                    Action::make('adicionar_agregados')
                        ->label('Adicionar coluna agregada')
                        ->icon('heroicon-o-plus')
                        ->disabled(fn (Get $get): bool => count($get->array('agregados')) >= 10)
                        ->action(fn (Get $get, Set $set) => $set('agregados', [
                            ...$get->array('agregados'), Str::uuid()->toString() => ['coluna' => null, 'funcao' => null],
                        ])),
                ])
                ->schema([
                    Repeater::make('agregados')
                        ->hiddenLabel()
                        ->defaultItems(0)
                        ->maxItems(10)
                        ->addable(false)
                        ->table([TableColumn::make('Agregar colunas'), TableColumn::make('Função')])
                        ->reorderable(false)
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => $this->actualizarColunasApresentadas($get, $set))
                        ->schema([
                            Select::make('coluna')
                                ->label('Agregar coluna')
                                ->options(fn (Get $get): array => $this->opcoesDeMetrica($get('../../dominio')))
                                ->native(false)
                                ->live()
                                ->afterStateUpdated(fn (Get $get, Set $set) => $set('funcao', $this->contaPorOmissaoDe($get('../../dominio'), $get('coluna'))))
                                ->required(),
                            Select::make('funcao')
                                ->label('Função')
                                ->options(fn (Get $get): array => $this->opcoesDeConta($get('../../dominio'), $get('coluna')))
                                ->native(false)
                                ->required(),
                        ]),
                ]),

            $this->seccaoDoLugar(),

            Section::make('Ordenar colunas')
                ->description('O primeiro nível ordena as linhas. Os seguintes resolvem os empates.')
                ->visible(fn (Get $get): bool => $this->eTabelaConfiguravel($get))
                ->headerActions([
                    Action::make('adicionar_ordens')
                        ->label('Adicionar nível de ordenação')
                        ->icon('heroicon-o-plus')
                        ->disabled(fn (Get $get): bool => count($get->array('ordens')) >= 10)
                        ->action(fn (Get $get, Set $set) => $set('ordens', [
                            ...$get->array('ordens'), Str::uuid()->toString() => ['coluna' => null, 'sentido' => 'asc'],
                        ])),
                ])
                ->schema([
                    Repeater::make('ordens')
                        ->hiddenLabel()
                        ->defaultItems(0)
                        ->maxItems(10)
                        ->addable(false)
                        ->table([TableColumn::make('Coluna'), TableColumn::make('Ordem')])
                        ->live()
                        ->schema([
                            Select::make('coluna')
                                ->label('Coluna')
                                ->options(fn (Get $get): array => $this->colunasApresentadas($get, '../../'))
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                ->native(false)
                                ->required(),
                            Select::make('sentido')
                                ->label('Ordem')
                                ->options(['asc' => 'Crescente', 'desc' => 'Decrescente'])
                                ->default('asc')
                                ->native(false)
                                ->required(),
                        ]),
                ]),

            Textarea::make('corpo')
                ->label('Texto')
                ->rows(4)
                ->visible(fn (Get $get): bool => $get('tipo') === TipoBlocoRelatorio::Texto->value)
                ->required(fn (Get $get): bool => $get('tipo') === TipoBlocoRelatorio::Texto->value),
        ];

        return [
            ...$campos,
            Hidden::make('ordem_das_colunas'),
            Hidden::make('rotulos_das_colunas')->default([]),
            $this->reorganizacaoDeColunas(),
            $this->seccaoDePreVisualizacao(),
        ];
    }

    /**
     * O lugar (1.º, 2.º...) pela medida escolhida, a maior primeiro; quem
     * empata partilha o lugar. «Dentro de» recomeca a contagem em cada turma,
     * classe ou o que se escolher. Os campos ficam gravados mesmo escondidos,
     * como quando eram campos ocultos.
     */
    private function seccaoDoLugar(): Section
    {
        return Section::make('Lugar')
            ->description('Numera as linhas pela medida escolhida: o maior valor fica em 1.º. Quem empata fica no mesmo lugar e o seguinte salta.')
            ->visible(fn (Get $get): bool => $this->eTabelaConfiguravel($get) && blank($get('campos_de_linha')))
            ->columns(2)
            ->schema([
                Toggle::make('ranking')
                    ->label('Mostrar o lugar')
                    ->live()
                    ->dehydratedWhenHidden()
                    ->columnSpanFull()
                    ->afterStateUpdated(function (Get $get, Set $set, ?bool $state): void {
                        if ($state && blank($get('ordenar_por'))) {
                            $set('ordenar_por', array_key_first($this->medidasParaOLugar($get)));
                        }

                        if (! $state) {
                            $set('lugar_dentro_de', $this->eTabelaDeLinhas($get) ? [] : null);
                        }

                        $this->actualizarColunasApresentadas($get, $set);
                    }),

                Select::make('ordenar_por')
                    ->label('Pela medida')
                    ->options(fn (Get $get): array => $this->medidasParaOLugar($get))
                    ->native(false)
                    ->live()
                    ->dehydratedWhenHidden()
                    ->visible(fn (Get $get): bool => (bool) $get('ranking'))
                    ->required(fn (Get $get): bool => (bool) $get('ranking') && $this->eTabelaConfiguravel($get))
                    ->afterStateUpdated(fn (Get $get, Set $set) => $this->actualizarColunasApresentadas($get, $set)),

                Select::make('lugar_dentro_de')
                    ->label('Lugar dentro de')
                    ->placeholder('A lista toda')
                    ->multiple(fn (Get $get): bool => $this->eTabelaDeLinhas($get))
                    ->options(fn (Get $get): array => $this->gruposParaOLugar($get))
                    ->native(false)
                    ->live()
                    ->dehydratedWhenHidden()
                    ->visible(fn (Get $get): bool => (bool) $get('ranking'))
                    ->helperText(fn (Get $get): string => $this->ajudaDoLugar($get))
                    ->afterStateUpdated(fn (Get $get, Set $set) => $this->actualizarColunasApresentadas($get, $set)),
            ]);
    }

    /**
     * So as medidas escolhidas para a tabela: o lugar conta-se sobre uma
     * coluna que a tabela mostra.
     *
     * @return array<string, string>
     */
    private function medidasParaOLugar(Get $get): array
    {
        $metricas = $this->opcoesDeMetrica((string) $get('dominio'));

        return array_intersect_key($metricas, array_flip(array_filter($get->array('colunas'), 'is_string')));
    }

    /**
     * As ajudas dao o exemplo com os campos da propria fonte, para fazerem
     * sentido em qualquer projecto.
     */
    private function ajudaDasLinhas(string $dominio): string
    {
        $ajuda = 'Cada combinação dos campos escolhidos gera uma linha.';
        [$primeiro, $segundo] = array_pad(array_values($this->opcoesDeDimensao($dominio)), 2, null);

        if ($primeiro === null || $segundo === null) {
            return $ajuda;
        }

        return $ajuda." Exemplo: {$primeiro} e {$segundo} gera uma linha por ".mb_strtolower($segundo).' em cada '.mb_strtolower($primeiro).'.';
    }

    private function ajudaDasFormulas(string $dominio): string
    {
        $ajuda = 'Fórmulas sobre as métricas destes dados: + − * / e parênteses.';
        $campos = array_values($this->dominioDe($dominio)?->camposCalculaveis() ?? []);

        return count($campos) < 2 ? $ajuda : $ajuda." Por exemplo: {$campos[0]} - {$campos[1]}";
    }

    private function ajudaDoLugar(Get $get): string
    {
        $ajuda = 'Sem nada, o lugar conta na lista toda.';
        $grupo = array_values($this->gruposParaOLugar($get))[0] ?? null;

        return $grupo === null ? $ajuda : $ajuda." Com «{$grupo}», recomeça em 1.º em cada ".mb_strtolower($grupo).'.';
    }

    /** @return array<string, string> */
    private function gruposParaOLugar(Get $get): array
    {
        $dimensoes = $this->opcoesDeDimensao((string) $get('dominio'));

        if ($this->eTabelaDeLinhas($get)) {
            return array_intersect_key($dimensoes, array_flip(array_filter($get->array('dimensoes'), 'is_string')));
        }

        return array_diff_key($dimensoes, [(string) $get('dimensao') => true]);
    }

    private function reorganizacaoDeColunas(): Section
    {
        return Section::make('Reorganizar as colunas')
            ->description('Arrasta as colunas ou usa as setas para mudar a sua posição.')
            ->visible(fn (Get $get): bool => $this->eTabelaConfiguravel($get))
            ->schema([
                Repeater::make('reordenacao_de_colunas')
                    ->label('Reordenação de colunas')
                    ->hiddenLabel()
                    ->defaultItems(0)
                    ->addable(false)
                    ->deleteAction(fn (Action $action): Action => $action
                        ->label('Retirar coluna')
                        ->action(function (array $arguments, Get $get, Set $set, Repeater $component): void {
                            $coluna = $component->getRawState()[$arguments['item'] ?? '']['coluna'] ?? null;

                            if (is_string($coluna) && isset($this->colunasApresentadas($get)[$coluna])) {
                                $this->retirarColunaDaTabela($get, $set, $coluna);
                            }
                        }))
                    ->reorderableWithButtons()
                    ->dehydrated(false)
                    ->table([
                        TableColumn::make('Coluna'),
                    ])
                    ->afterStateHydrated(fn (Get $get, Set $set) => $this->sincronizarReordenacaoDeColunas($get, $set))
                    ->afterStateUpdated(function (Get $get, Set $set, ?array $state): void {
                        $set('ordem_das_colunas', $this->ordemApresentada($get, array_column($state ?? [], 'coluna')));
                    })
                    ->schema([
                        Hidden::make('coluna'),
                        TextInput::make('nome')
                            ->label('Nome da coluna')
                            ->placeholder(fn (Get $get): string => $this->colunasApresentadas($get, '../../')[$get('coluna')] ?? '')
                            ->maxLength(120)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                                $coluna = $get('coluna');
                                $originais = $this->colunasApresentadas($get, '../../');
                                if (! is_string($coluna) || ! isset($originais[$coluna])) {
                                    return;
                                }

                                $rotulos = $get->array('../../rotulos_das_colunas');
                                $nome = mb_substr(trim($state ?? ''), 0, 120);
                                if ($nome === '' || $nome === $originais[$coluna]) {
                                    unset($rotulos[$coluna]);
                                } else {
                                    $rotulos[$coluna] = $nome;
                                }

                                $set('nome', $nome === '' ? $originais[$coluna] : $nome);
                                $set('../../rotulos_das_colunas', $rotulos);
                            }),
                    ]),
            ]);
    }

    private function retirarColunaDaTabela(Get $get, Set $set, string $coluna): void
    {
        if (str_starts_with($coluna, 'linha_')) {
            $set('campos_de_linha', array_values(array_diff($get->array('campos_de_linha'), [substr($coluna, strlen('linha_'))])));
        } else {
            foreach (['dimensoes', 'colunas', 'colunas_de_nomes'] as $campo) {
                $set($campo, array_values(array_diff($get->array($campo), [$coluna])));
            }

            // Numa fonte simples a coluna da categoria chama-se "dimensao" e a
            // escolha esta guardada em "dimensoes" com a chave verdadeira.
            if ($coluna === 'dimensao' && ! $this->eFonte($get('dominio'))) {
                $set('dimensoes', []);
            }

            if ($coluna === 'dimensao' || $coluna === $get('dimensao')) {
                $set('dimensao', $get->array('dimensoes')[0] ?? null);
            }

            if (in_array($coluna, ['lugar', 'grupo'], true)) {
                $set('lugar_dentro_de', null);
            }
            if ($coluna === 'lugar') {
                $set('ranking', false);
            }

            $dominio = $this->dominioDe($get('dominio'));
            $set('agregados', array_filter($get->array('agregados'), fn (array $item): bool => ! in_array(
                $coluna, array_column(AgregadosDoBloco::de($dominio, [$item]), 'chave'), true,
            )));
        }

        foreach (['colunas_calculadas', 'calculos_por_linha'] as $campo) {
            $set($campo, array_filter($get->array($campo), fn (array $item): bool => ($item['chave'] ?? null) !== $coluna));
        }

        $rotulos = $get->array('rotulos_das_colunas');
        unset($rotulos[$coluna]);
        $set('rotulos_das_colunas', $rotulos);
        $this->actualizarColunasApresentadas($get, $set);
    }

    private function sincronizarReordenacaoDeColunas(Get $get, Set $set): void
    {
        $itens = [];
        $rotulos = array_replace($this->colunasApresentadas($get), $get->array('rotulos_das_colunas'));

        foreach ($this->ordemApresentada($get, $get->array('ordem_das_colunas')) as $coluna) {
            $itens[sha1($coluna)] = ['coluna' => $coluna, 'nome' => $rotulos[$coluna]];
        }

        $set('reordenacao_de_colunas', $itens);
    }

    private function usaPainelDeCampos(Get $get): bool
    {
        return $get('tipo') === TipoBlocoRelatorio::Tabela->value && ! $this->eBlocoDeRanking($get);
    }

    private function painelFonteEColunas(): View
    {
        return View::make('relatorios::filament.fonte-e-colunas')
            ->visible(fn (Get $get): bool => $this->usaPainelDeCampos($get))
            ->viewData(function (Get $get, View $component): array {
                $fonte = $get('dominio');
                $colunas = $this->colunasApresentadas($get);

                return [
                    'caminho' => $component->getContainer()->getStatePath(),
                    'tabelas' => $this->opcoesDeDominio(),
                    'gruposDeTabelas' => $this->opcoesDeDominioAgrupadas(),
                    'fonte' => $fonte,
                    'descricao' => $this->dominioDe($fonte)?->descricao(),
                    'campos' => $this->camposSeleccionaveis($fonte),
                    'variasDimensoes' => $this->eFonte($fonte),
                    'dimensoes' => $this->eFonte($fonte) ? $get->array('dimensoes') : array_filter([$get('dimensao')]),
                    'metricas' => $get->array('colunas'),
                    'camposDeLinha' => $get->array('campos_de_linha'),
                    'seleccionadas' => array_replace($colunas, array_intersect_key($get->array('rotulos_das_colunas'), $colunas)),
                    'ordem' => $this->ordemApresentada($get, $get->array('ordem_das_colunas')),
                ];
            });
    }

    /**
     * Um campo, uma caixa. A mesma chave nao volta a aparecer como detalhe
     * depois de ja ser grupo ou medida: era isso que desmarcava a outra.
     *
     * @return list<array{chave: string, nome: string, tipo: string}>
     */
    private function camposSeleccionaveis(?string $fonte): array
    {
        $campos = [];

        foreach ($this->opcoesDeDimensao($fonte) as $chave => $nome) {
            $campos[$chave] = ['chave' => $chave, 'nome' => $nome, 'tipo' => 'dimensao'];
        }

        foreach ($this->opcoesDeMetrica($fonte) as $chave => $nome) {
            $campos[$chave] ??= ['chave' => $chave, 'nome' => $nome, 'tipo' => 'medida'];
        }

        foreach ($this->dominioDe($fonte)?->colunasDoDetalhe() ?? [] as $chave => $nome) {
            $campos[$chave] ??= ['chave' => $chave, 'nome' => $nome, 'tipo' => 'linha'];
        }

        return array_values($campos);
    }

    public function seleccionarFonteDoEditor(string $caminho, string $fonte): void
    {
        $this->exigirBlocoDoEditor($caminho);
        abort_unless(array_key_exists($fonte, $this->opcoesDeDominio()), 422);

        if (data_get($this, $caminho.'.dominio') !== $fonte) {
            $this->alterarCampoDoEditor($caminho, 'dominio', $fonte);
        }
    }

    public function seleccionarCamposDoEditor(string $caminho, array $dimensoes, array $medidas, array $camposDeLinha = []): void
    {
        $this->exigirBlocoDoEditor($caminho);
        $fonte = data_get($this, $caminho.'.dominio');
        abort_unless(is_string($fonte) && $this->dominioDe($fonte) !== null, 422);

        $camposDeLinha = array_values(array_unique(array_intersect(array_filter($camposDeLinha, 'is_string'), array_keys($this->dominioDe($fonte)->colunasDoDetalhe()))));
        $this->alterarCampoDoEditor($caminho, 'campos_de_linha', $camposDeLinha);

        $dimensoes = array_values(array_unique(array_intersect(array_filter($dimensoes, 'is_string'), array_keys($this->opcoesDeDimensao($fonte)))));
        $medidas = array_values(array_unique(array_intersect(array_filter($medidas, 'is_string'), array_keys($this->opcoesDeMetrica($fonte)))));

        if ($this->eFonte($fonte)) {
            $this->alterarCampoDoEditor($caminho, 'dimensoes', $dimensoes);
        } else {
            // Numa fonte simples a tabela tem uma so categoria. Vai tambem para
            // "dimensoes": o campo "dimensao" vive na seccao do grafico, que na
            // tabela esta escondida, e o que esta dentro dela nao se grava.
            $this->alterarCampoDoEditor($caminho, 'dimensao', $dimensoes[0] ?? null);
            $this->alterarCampoDoEditor($caminho, 'dimensoes', array_slice($dimensoes, 0, 1));
        }

        $this->alterarCampoDoEditor($caminho, 'colunas', $medidas);
    }

    private function exigirBlocoDoEditor(string $caminho): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(preg_match('/^data\.blocos\.[a-z0-9-]+$/D', $caminho) && data_get($this, $caminho.'.tipo') === TipoBlocoRelatorio::Tabela->value, 404);
        abort_if($this->eRanking(data_get($this, $caminho.'.dominio')), 422);
    }

    private function alterarCampoDoEditor(string $caminho, string $chave, mixed $valor): void
    {
        $campo = $this->form->getComponentByStatePath($caminho.'.'.$chave, withHidden: true, withAbsoluteStatePath: true);
        abort_if($campo === null, 404);
        $campo->state($valor)->callAfterStateUpdated();
    }

    /** @return array<string, string> */
    private function opcoesDeMedidaNoBloco(Get $get): array
    {
        $fonte = $get('dominio');
        $opcoes = $this->opcoesDeMetrica($fonte);
        $dominio = $this->dominioDe($fonte);

        if ($get('tipo') !== TipoBlocoRelatorio::Grafico->value || ! ($dominio instanceof FonteDeLinhas)) {
            return $opcoes;
        }

        return $opcoes + app(MedidasDosGraficos::class)->disponiveis((string) $this->empresa(), $dominio)
            ->map(fn ($medida): string => $medida->rotulo())
            ->all();
    }

    private function criarMedida(string $campo, string $funcao): Action
    {
        return Action::make('criar_medida_'.$campo)
            ->label('Criar medida')
            ->icon('heroicon-o-plus')
            ->iconButton()
            ->visible(fn (Get $get): bool => $get('tipo') === TipoBlocoRelatorio::Grafico->value && $this->eFonte($get('dominio')))
            ->modalHeading('Criar medida')
            ->modalSubmitActionLabel('Guardar e aplicar')
            ->schema(function (Get $get): array {
                $dominio = $this->dominioDe($get('dominio'));
                $campos = $dominio === null ? [] : app(MedidasDosGraficos::class)->campos($dominio);

                return [
                    TextInput::make('nome')->label('Nome da medida')->required()->maxLength(120),
                    CodeEditor::make('formula')
                        ->label('Fórmula')
                        ->language(Language::Sql)
                        ->helperText('Sem um valor numérico para algum campo, a medida fica vazia.')
                        ->required()
                        ->rule('max:1000'),
                    Select::make('campo')
                        ->label('Inserir campo')
                        ->options($campos)
                        ->live()
                        ->dehydrated(false)
                        ->afterStateUpdated(function (Get $get, Set $set): void {
                            if (filled($get('campo'))) {
                                $set('formula', $get('formula').'['.$get('campo').']');
                                $set('campo', null);
                            }
                        }),
                ];
            })
            ->action(function (array $data, Get $get, Set $set, Action $action) use ($campo, $funcao): void {
                $dominio = $this->dominioDe($get('dominio'));
                abort_unless($dominio instanceof FonteDeLinhas, 422);

                try {
                    $medida = app(MedidasDosGraficos::class)->guardar(
                        (string) $this->empresa(),
                        $dominio,
                        $data['nome'],
                        trim($data['formula']),
                    );

                    $outra = $campo === 'metrica' ? 'metrica_secundaria' : 'metrica';
                    if ($get($outra) === $medida->chaveDaMetrica()) {
                        throw new FormulaInsegura('Esta medida já está aplicada à outra série.');
                    }
                } catch (FormulaInsegura $erro) {
                    Notification::make()->danger()->title($erro->getMessage())->send();
                    $action->halt();
                }

                $set($campo, $medida->chaveDaMetrica());
                $set($funcao, MetricaDeRelatorio::MEDIA);
            });
    }

    private function calculosPorLinha(): Section
    {
        return Section::make('Colunas calculadas')
            ->description('Cria valores por linha com regras, fórmulas ou expressões SQL.')
            ->visible(fn (Get $get): bool => $this->usaPainelDeCampos($get) && filled($get('campos_de_linha')))
            ->headerActions([
                Action::make('nova_coluna_por_linha')
                    ->label('Coluna calculada')
                    ->icon('heroicon-o-plus')
                    ->disabled(fn (Get $get): bool => count($get->array('calculos_por_linha')) >= 10)
                    ->action(fn (Get $get, Set $set) => $set('calculos_por_linha', [
                        ...$get->array('calculos_por_linha'),
                        Str::uuid()->toString() => ['chave' => 'calculada_'.str_replace('-', '', Str::uuid()->toString()), 'modo' => 'regra'],
                    ])),
            ])
            ->schema([
                Repeater::make('calculos_por_linha')
                    ->afterStateUpdated(fn (Get $get, Set $set) => $this->actualizarColunasApresentadas($get, $set))
                    ->hiddenLabel()
                    ->defaultItems(0)
                    ->addable(false)
                    ->maxItems(10)
                    ->live()
                    ->itemLabel(fn (array $state): string => $state['rotulo'] ?? 'Coluna calculada')
                    ->schema([
                        Hidden::make('chave'),
                        TextInput::make('rotulo')->label('Nome da coluna')->required()->maxLength(120),
                        Select::make('modo')->label('Modo')->options([
                            'regra' => 'Regra visual',
                            'formula' => 'Fórmula entre campos',
                            'sql' => 'Expressão SQL',
                        ])->default('regra')->required()->live(),
                        Select::make('campo')
                            ->label('Se o campo')
                            ->options(fn (Get $get): array => $this->dominioDe($get('../../dominio'))?->colunasDoDetalhe() ?? [])
                            ->visible(fn (Get $get): bool => $get('modo') === 'regra')
                            ->required(fn (Get $get): bool => $get('modo') === 'regra'),
                        TextInput::make('comparar')->label('For igual a')->maxLength(200)
                            ->visible(fn (Get $get): bool => $get('modo') === 'regra'),
                        TextInput::make('se_sim')->label('Valor na célula se a condição se verificar')->maxLength(200)
                            ->visible(fn (Get $get): bool => $get('modo') === 'regra'),
                        TextInput::make('se_nao')->label('Valor na célula nos restantes casos')->maxLength(200)
                            ->visible(fn (Get $get): bool => $get('modo') === 'regra'),
                        CodeEditor::make('expressao')
                            ->label(fn (Get $get): string => $get('modo') === 'sql' ? 'Expressão SQL' : 'Fórmula')
                            ->language(Language::Sql)
                            ->visible(fn (Get $get): bool => $get('modo') !== 'regra')
                            ->required(fn (Get $get): bool => $get('modo') !== 'regra')
                            ->rule('max:2000')
                            ->rule(function (Get $get): Closure {
                                $dominio = $this->dominioDe($get('../../dominio'));
                                $modo = $get('modo');

                                return static function (string $attribute, mixed $value, Closure $fail) use ($dominio, $modo): void {
                                    if ($dominio !== null && is_string($value)) {
                                        try {
                                            app(ColunasPorLinha::class)->preparar($dominio, ['modo' => $modo, 'expressao' => $value]);
                                        } catch (FormulaInsegura $erro) {
                                            $fail($erro->getMessage());
                                        }
                                    }
                                };
                            }),
                    ]),
            ]);
    }

    /** @return array<int, Component|Field> */
    private function camposDoGrafico(): array
    {
        $grafico = TipoBlocoRelatorio::Grafico->value;
        $semQuery = fn (Get $get): bool => $get('tipo') === $grafico && blank($get('consulta_grafico'));
        $comTabela = fn (Get $get): bool => filled($get('dominio'));
        $segunda = fn (Get $get): bool => $semQuery($get) && in_array($get('feitio'), ['coluna', 'barra', 'misto'], true);

        return [
            Hidden::make('feitio')->default('coluna')->live(),

            Select::make('tipo_de_grafico')
                ->label('Tipo de gráfico')
                ->placeholder('Escolher tipo')
                ->options([
                    'donut' => 'Donut',
                    'barras' => 'Barras',
                    'linha' => 'Linhas',
                    'misto' => 'Barras e linha',
                ])
                ->native(false)
                ->live()
                ->dehydrated(false)
                ->visible(fn (Get $get): bool => $get('tipo') === $grafico)
                ->required(fn (Get $get): bool => $get('tipo') === $grafico && $comTabela($get))
                ->afterStateHydrated(function (Select $component, Get $get): void {
                    $component->state(match ($get('feitio')) {
                        'barra', 'coluna' => 'barras',
                        'misto' => 'misto',
                        'linha' => 'linha',
                        'queijo', 'donut' => 'donut',
                        default => null,
                    });
                })
                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                    if ($state === 'barras' && blank($get('orientacao_das_barras'))) {
                        $set('orientacao_das_barras', 'vertical');
                    }

                    $set('feitio', match ($state) {
                        'donut' => 'donut',
                        'barras' => $get('orientacao_das_barras') === 'horizontal' ? 'barra' : 'coluna',
                        'misto' => 'misto',
                        'linha' => 'linha',
                        default => null,
                    });
                }),

            Select::make('orientacao_das_barras')
                ->label('Orientação')
                ->options(['vertical' => 'Vertical', 'horizontal' => 'Horizontal'])
                ->default('vertical')
                ->native(false)
                ->live()
                ->dehydrated(false)
                ->visible(fn (Get $get): bool => $semQuery($get) && in_array($get('feitio'), ['coluna', 'barra'], true))
                ->afterStateHydrated(function (Select $component, Get $get): void {
                    $component->state($get('feitio') === 'barra' ? 'horizontal' : 'vertical');
                })
                ->afterStateUpdated(fn (?string $state, Set $set) => $set('feitio', $state === 'horizontal' ? 'barra' : 'coluna')),

            Select::make('dimensao')
                ->label('Categoria')
                ->placeholder('Escolher categoria')
                ->options(fn (Get $get): array => $this->opcoesDeDimensao((string) $get('dominio')))
                ->native(false)
                ->live()
                ->disabled(fn (Get $get): bool => ! $comTabela($get))
                ->dehydratedWhenHidden(true)
                ->afterStateUpdated(fn (Get $get, Set $set) => $this->actualizarColunasApresentadas($get, $set))
                ->visible(fn (Get $get): bool => $semQuery($get))
                ->required(fn (Get $get): bool => $semQuery($get) && $comTabela($get)),

            Select::make('metrica')
                ->label(fn (Get $get): string => match (true) {
                    $get('tipo') === TipoBlocoRelatorio::Numero->value => 'Métrica',
                    $get('feitio') === 'misto' => 'Medida das barras',
                    default => 'Medida',
                })
                ->placeholder('Escolher medida')
                ->options(fn (Get $get): array => $this->opcoesDeMedidaNoBloco($get))
                ->native(false)
                ->suffixAction($this->criarMedida('metrica', 'conta'))
                ->live()
                ->disabled(fn (Get $get): bool => $get('tipo') === $grafico && ! $comTabela($get))
                ->afterStateUpdated(fn (Set $set, Get $get): mixed => $set('conta', $this->contaPorOmissaoDe((string) $get('dominio'), (string) $get('metrica'))))
                ->visible(fn (Get $get): bool => ($get('tipo') === TipoBlocoRelatorio::Numero->value || $semQuery($get)))
                ->required(fn (Get $get): bool => $get('tipo') === TipoBlocoRelatorio::Numero->value || ($semQuery($get) && $comTabela($get))),

            Select::make('conta')
                ->label('Cálculo')
                ->options(fn (Get $get): array => $this->opcoesDeConta((string) $get('dominio'), (string) $get('metrica')))
                ->native(false)
                ->live()
                ->visible(fn (Get $get): bool => ($get('tipo') === TipoBlocoRelatorio::Numero->value || $semQuery($get)) && filled($get('metrica')))
                ->required(fn (Get $get): bool => ($get('tipo') === TipoBlocoRelatorio::Numero->value || $semQuery($get)) && filled($get('metrica'))),

            Select::make('metrica_secundaria')
                ->label(fn (Get $get): string => $get('feitio') === 'misto' ? 'Medida da linha' : 'Segunda medida')
                ->placeholder('Escolher medida')
                ->options(fn (Get $get): array => Arr::except($this->opcoesDeMedidaNoBloco($get), [(string) $get('metrica')]))
                ->native(false)
                ->suffixAction($this->criarMedida('metrica_secundaria', 'conta_secundaria'))
                ->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => $set('conta_secundaria', $this->contaPorOmissaoDe($get('dominio'), $get('metrica_secundaria'))))
                ->visible($segunda)
                ->required(fn (Get $get): bool => $semQuery($get) && $comTabela($get) && $get('feitio') === 'misto'),

            Select::make('conta_secundaria')
                ->label('Cálculo da segunda medida')
                ->options(fn (Get $get): array => $this->opcoesDeConta($get('dominio'), $get('metrica_secundaria')))
                ->native(false)
                ->live()
                ->visible(fn (Get $get): bool => $segunda($get) && filled($get('metrica_secundaria'))),

            TextInput::make('rotulo_da_medida')
                ->label('Nome da primeira série')
                ->maxLength(120)
                ->live(onBlur: true)
                ->visible(fn (Get $get): bool => $semQuery($get) && filled($get('metrica')) && ($get('feitio') !== 'linha' || blank($get('serie_por')))),

            TextInput::make('rotulo_da_segunda_medida')
                ->label('Nome da segunda série')
                ->maxLength(120)
                ->live(onBlur: true)
                ->visible(fn (Get $get): bool => $segunda($get) && filled($get('metrica_secundaria'))),

            Select::make('serie_por')
                ->label('Série por')
                ->placeholder('Uma série')
                ->options(fn (Get $get): array => Arr::except($this->opcoesDeDimensao($get('dominio')), [(string) $get('dimensao')]))
                ->native(false)
                ->live()
                ->visible(fn (Get $get): bool => $semQuery($get) && $get('feitio') === 'linha' && $this->eFonte($get('dominio'))),

            Toggle::make('ordenar_grafico')
                ->label('Maior valor primeiro')
                ->live()
                ->visible(fn (Get $get): bool => $semQuery($get) && in_array($get('feitio'), ['coluna', 'barra'], true)),
        ];
    }

    private function consultaDoGrafico(): Section
    {
        return Section::make('Configurar gráfico')
            ->heading(fn (Get $get): string => $get('tipo') === TipoBlocoRelatorio::Numero->value ? 'Medida' : 'Configurar gráfico')
            ->description(fn (Get $get): string => $get('tipo') !== TipoBlocoRelatorio::Grafico->value
                ? 'Escolhe o que este número conta.'
                : (filled($get('consulta_grafico'))
                    ? 'O gráfico usa a query e os filtros do bloco.'
                    : 'Configura os dados e a apresentação do gráfico.'))
            ->visible(fn (Get $get): bool => in_array($get('tipo'), [TipoBlocoRelatorio::Grafico->value, TipoBlocoRelatorio::Numero->value], true))
            ->columnSpanFull()
            ->columns(2)
            ->schema($this->camposDoGrafico())
            ->headerActions([
                Action::make('escrever_query')
                    ->label('Escrever query')
                    ->visible(fn (Get $get): bool => $this->eFonte($get('dominio')))
                    ->modalHeading('Query do gráfico')
                    ->modalSubmitActionLabel('Aplicar ao gráfico')
                    ->fillForm(fn (Get $get): array => ['sql' => $get('consulta_grafico')])
                    ->schema([
                        CodeEditor::make('sql')
                            ->label('SQL')
                            ->language(Language::Sql)
                            ->helperText('SELECT com categoria, uma ou duas medidas COUNT(*), AVG ou SUM, WHERE opcional e GROUP BY. Usa AS para dar nome à série.')
                            ->required()
                            ->rule('max:4000'),
                    ])
                    ->action(function (array $data, Get $get, Set $set, Action $action): void {
                        $dominio = $this->dominioDe($get('dominio'));
                        abort_unless($dominio instanceof FonteDeLinhas, 422);

                        try {
                            $consulta = app(ConsultaDoGrafico::class)->ler($data['sql'], $dominio);
                            if (($get('feitio') === 'misto' && count($consulta['escolhas']) !== 2)
                                || (in_array($get('feitio'), ['donut', 'queijo'], true) && count($consulta['escolhas']) !== 1)) {
                                throw new ConsultaInvalida('O tipo de gráfico seleccionado é incompatível com este número de medidas.');
                            }
                        } catch (ConsultaInvalida $erro) {
                            Notification::make()->danger()->title($erro->getMessage())->send();
                            $action->halt();
                        }

                        $set('consulta_grafico', $data['sql']);
                    }),
                Action::make('limpar_query')
                    ->label('Remover query')
                    ->visible(fn (Get $get): bool => filled($get('consulta_grafico')))
                    ->action(fn (Set $set) => $set('consulta_grafico', null)),
            ]);
    }

    private function filtrosAvancadosDoEditor(): Section
    {
        return Section::make('Filtros avançados deste bloco')
            ->description('Os filtros do bloco são aplicados antes de gerar a tabela ou o gráfico.')
            ->visible(fn (Get $get): bool => $get('tipo') !== TipoBlocoRelatorio::Texto->value
                && ($this->dominioDe($get('dominio'))?->restricoes() ?? []) !== [])
            ->headerActions([
                Action::make('seleccionar_filtros_do_bloco')
                    ->icon('heroicon-o-plus')
                    ->label(fn (Get $get): string => filled($get('filtros_do_bloco')) ? 'Refinar critérios' : 'Adicionar filtro')
                    ->modalHeading('Seleccionar filtros')
                    ->modalSubmitActionLabel('Concluído')
                    ->fillForm(fn (Get $get): array => ['regras' => $get->array('filtros_do_bloco')])
                    ->schema(fn (Get $get): array => [
                        ArvoreDeRegras::make('regras')
                            ->hiddenLabel()
                            ->constraints($this->dominioDe($get('dominio'))?->restricoes() ?? []),
                    ])
                    ->action(fn (array $data, Set $set) => $set('filtros_do_bloco', (array) ($data['regras'] ?? []))),
            ])
            ->schema([
                Placeholder::make('resumo_dos_filtros')->hiddenLabel()
                    ->content(fn (Get $get): string => filled($get('filtros_do_bloco'))
                        ? 'Filtros aplicados a este bloco.'
                        : 'Sem filtros neste grupo.'),
            ]);
    }

    private function eTabelaConfiguravel(Get $get): bool
    {
        return $get('tipo') === TipoBlocoRelatorio::Tabela->value
            && filled($get('dominio')) && ! $this->eBlocoDeRanking($get);
    }

    /** @return array<string, string> */
    private function colunasApresentadas(Get $get, string $prefixo = ''): array
    {
        $camposDeLinha = $get->array($prefixo.'campos_de_linha');
        $detalhes = $this->dominioDe($get($prefixo.'dominio'))?->colunasDoDetalhe() ?? [];
        $linhas = collect($detalhes)
            ->only($camposDeLinha)
            ->mapWithKeys(fn (string $rotulo, string $chave): array => ['linha_'.$chave => $rotulo])
            ->all()
            + array_column($this->calculosPorLinhaValidos(
                $get($prefixo.'dominio'),
                $get->array($prefixo.'calculos_por_linha'),
            ), 'rotulo', 'chave');

        $colunas = $linhas + $this->opcoesParaOrdenar($get, $prefixo);

        if ($get($prefixo.'ranking') && filled($get($prefixo.'ordenar_por'))) {
            $grupo = $this->eTabelaDeLinhas($get, $prefixo) ? null : $get($prefixo.'lugar_dentro_de');
            $rotulo = $this->opcoesDeDimensao($get($prefixo.'dominio'))[$grupo] ?? null;
            $colunas = ['lugar' => 'Lugar'] + ($rotulo === null ? [] : ['grupo' => $rotulo]) + $colunas;
        }

        foreach ($get->array($prefixo.'colunas_calculadas') as $calculada) {
            if (filled($calculada['chave'] ?? null)) {
                $colunas[$calculada['chave']] = $calculada['rotulo'] ?? $calculada['chave'];
            }
        }

        return $colunas + array_column(
            AgregadosDoBloco::de($this->dominioDe($get($prefixo.'dominio')), $get->array($prefixo.'agregados')),
            'rotulo',
            'chave',
        );
    }

    /** @return list<string> */
    private function ordemApresentada(Get $get, array $ordem): array
    {
        $disponiveis = array_keys($this->colunasApresentadas($get));

        // O Lugar acabado de ligar entra a frente, como num ranking; as outras
        // colunas novas vao para o fim.
        $lugar = in_array('lugar', $disponiveis, true) && ! in_array('lugar', $ordem, true) ? ['lugar'] : [];

        return array_values(array_unique([...$lugar, ...array_intersect($ordem, $disponiveis), ...$disponiveis]));
    }

    private function actualizarColunasApresentadas(Get $get, Set $set): void
    {
        if (! $this->eTabelaConfiguravel($get)) {
            return;
        }

        if (filled($get('ordenar_por')) && ! isset($this->opcoesParaOrdenar($get)[$get('ordenar_por')])) {
            $set('ordenar_por', $get('ranking') ? ($get->array('colunas')[0] ?? null) : null);
        }

        if ($this->eTabelaDeLinhas($get)) {
            $set('lugar_dentro_de', array_values(array_intersect($get->array('lugar_dentro_de'), $get->array('dimensoes'))));
        }

        $disponiveis = $this->colunasApresentadas($get);
        $set('ordens', array_filter($get->array('ordens'), fn (array $ordem): bool => isset($disponiveis[$ordem['coluna'] ?? ''])));

        $set('ordem_das_colunas', $this->ordemApresentada($get, $get->array('ordem_das_colunas')));
        $this->sincronizarReordenacaoDeColunas($get, $set);
    }

    private function campoTipoDoBloco(): Select
    {
        return Select::make('tipo')
            ->label('Tipo de bloco')
            ->options([
                TipoBlocoRelatorio::Grafico->value => 'Gráfico',
                TipoBlocoRelatorio::Tabela->value => 'Tabela',
                TipoBlocoRelatorio::Numero->value => 'Número',
                TipoBlocoRelatorio::Texto->value => 'Texto',
            ])
            ->native(false)
            ->live()
            ->required()
            // "../../tipo" sai do item do repetidor (dois niveis) ate ao tipo
            // do RELATORIO, do passo 1, que e outra chave e outro vocabulario.
            ->hidden(fn (Get $get): bool => $this->eTipoSimples($get('../../tipo')))
            ->default(fn (Get $get): ?string => $this->tipoDeBlocoDoRelatorio($get('../../tipo')))
            // So ->hidden() tira o campo da desidratacao e o estado chegava
            // sem a chave do tipo. Com dehydrated(true) o valor forcado chega
            // sempre a gravacao, que mesmo assim tem a sua propria rede.
            ->dehydrated(true);
    }

    private function repetidorDeColunasCalculadas(): Repeater
    {
        return Repeater::make('colunas_calculadas')
            ->afterStateUpdated(fn (Get $get, Set $set) => $this->actualizarColunasApresentadas($get, $set))
            ->hiddenLabel()
            ->addActionLabel('Acrescentar coluna calculada')
            ->defaultItems(0)
            ->collapsible()
            ->itemLabel(fn (array $state): ?string => $state['rotulo'] ?? null)
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('rotulo')
                        ->label('Nome')
                        ->required()
                        ->maxLength(60)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                            if (blank($get('chave'))) {
                                $set('chave', Str::slug((string) $state, '_'));
                            }
                        }),

                    TextInput::make('chave')
                        ->label('Chave interna')
                        ->required()
                        ->maxLength(60)
                        ->helperText('Sai do nome: só letras, números e «_».')
                        ->rule('regex:/^[a-z][a-z0-9_]*$/'),
                ]),

                TextInput::make('formula')
                    ->label('Fórmula')
                    ->required()
                    ->live(onBlur: true)
                    ->helperText('Os sinais + − * / e parênteses sobre as métricas dos dados deste bloco.')
                    ->rule(function (Get $get): Closure {
                        // "../../dominio" sai deste item de colunas calculadas
                        // (dois niveis) ate ao dominio do BLOCO que o contem.
                        $dominio = $this->dominioDe((string) $get('../../dominio'));

                        return function (string $attribute, mixed $value, Closure $fail) use ($dominio): void {
                            if ($dominio === null) {
                                $fail('Escolhe primeiro os dados do bloco.');

                                return;
                            }

                            try {
                                app(AvaliadorDeFormulas::class)->validar((string) $value, $dominio->camposCalculaveis());
                            } catch (FormulaInsegura $e) {
                                $fail($e->getMessage());
                            }
                        };
                    }),
            ]);
    }

    /**
     * Seccao com o widget certo, chaveada por um resumo da
     * configuracao do item: mudar a dimensao, a metrica, a conta ou o feitio
     * troca a chave e o Livewire monta um componente NOVO em vez de
     * reaproveitar um ja montado com a configuracao antiga.
     *
     * So fica visivel quando o bloco ja tem os campos MINIMOS do seu tipo. Uma
     * seccao dobravel dentro de um item de repetidor so avalia o seu esquema a
     * serio na primeira vez que fica visivel: ficar visivel cedo de mais
     * prendia o widget numa configuracao vazia mesmo depois de a pessoa
     * preencher o resto.
     */
    private function seccaoDePreVisualizacao(): Section
    {
        return Section::make('Pré-visualizar o bloco')
            ->icon('heroicon-o-eye')
            ->collapsible()
            ->visible(fn (Get $get): bool => $this->blocoTemOMinimo($get))
            ->schema(function (Get $get, Section $component): array {
                $item = $this->estadoDoItem($get);
                $raiz = $this->estadoDaRaizDesdeOItem($get);
                $configuracao = $this->configuracaoDoBloco($item, $raiz, false);

                return [
                    Livewire::make($this->widgetDoTipo($item['tipo']), ['configuracao' => $configuracao])
                        ->key('previsualizar-bloco-'.md5($component->getContainer()->getStatePath().json_encode($configuracao))),
                ];
            });
    }

    private function blocoTemOMinimo(Get $get): bool
    {
        if (blank($get('dominio'))) {
            return false;
        }

        return match ($get('tipo')) {
            TipoBlocoRelatorio::Grafico->value => filled($get('consulta_grafico')) || (filled($get('dimensao')) && filled($get('metrica')) && filled($get('conta'))
                && ($get('feitio') !== 'misto' || filled($get('metrica_secundaria')))),
            TipoBlocoRelatorio::Tabela->value => filled($get('campos_de_linha')) || $this->eRanking((string) $get('dominio'))
                || ($this->eFonte((string) $get('dominio')) && filled($get('dimensoes')) && (filled($get('colunas')) || filled($get('colunas_de_nomes')) || filled($get('agregados'))))
                || (filled($get('dimensao')) && (filled($get('colunas')) || filled($get('agregados'))))
                || AgregadosDoBloco::de($this->dominioDe($get('dominio')), $get->array('agregados')) !== [],
            TipoBlocoRelatorio::Numero->value => filled($get('metrica')) && filled($get('conta')),
            default => false,
        };
    }

    private function pedeAgrupamento(Get $get): bool
    {
        return in_array($get('tipo'), [TipoBlocoRelatorio::Grafico->value, TipoBlocoRelatorio::Tabela->value], true)
            && ! $this->eBlocoDeRanking($get)
            && ! $this->eTabelaDeLinhas($get) && blank($get('campos_de_linha'));
    }

    private function eTabelaDeLinhas(Get $get, string $prefixo = ''): bool
    {
        return $get($prefixo.'tipo') === TipoBlocoRelatorio::Tabela->value
            && $this->eFonte((string) $get($prefixo.'dominio'));
    }

    private function eFonte(?string $chave): bool
    {
        return $this->dominioDe($chave) instanceof FonteDeLinhas;
    }

    private function eBlocoDeRanking(Get $get): bool
    {
        return $get('tipo') === TipoBlocoRelatorio::Tabela->value
            && $this->eRanking((string) $get('dominio'));
    }

    private function eRanking(?string $chave): bool
    {
        return $this->dominioDe($chave) instanceof FontePronta;
    }

    /** @return array<string, string> */
    private function opcoesDeDimensao(?string $chave): array
    {
        return collect($this->dominioDe($chave)?->dimensoes() ?? [])
            ->mapWithKeys(fn (DimensaoDeRelatorio $d): array => [$d->chave => $d->rotulo])
            ->all();
    }

    /** @return array<string, string> */
    private function opcoesParaOrdenar(Get $get, string $prefixo = ''): array
    {
        $opcoes = [];
        $dimensoes = $this->opcoesDeDimensao((string) $get($prefixo.'dominio'));

        if ($this->eTabelaDeLinhas($get, $prefixo)) {
            foreach ([...(array) $get($prefixo.'dimensoes'), ...(array) $get($prefixo.'colunas_de_nomes')] as $chave) {
                if (is_string($chave) && isset($dimensoes[$chave])) {
                    $opcoes[$chave] = $dimensoes[$chave];
                }
            }
        } elseif (filled($get($prefixo.'dimensao')) && isset($dimensoes[(string) $get($prefixo.'dimensao')])) {
            $opcoes['dimensao'] = $dimensoes[(string) $get($prefixo.'dimensao')];
        }

        $metricas = $this->opcoesDeMetrica((string) $get($prefixo.'dominio'));
        foreach ($get->array($prefixo.'colunas') as $chave) {
            if (is_string($chave) && isset($metricas[$chave])) {
                $opcoes[$chave] = $metricas[$chave];
            }
        }

        return $opcoes;
    }

    /** @return array<string, string> */
    private function opcoesDeMetrica(?string $chave): array
    {
        return collect($this->dominioDe($chave)?->metricas() ?? [])
            ->mapWithKeys(fn (MetricaDeRelatorio $m): array => [$m->chave => $m->rotulo])
            ->all();
    }

    /**
     * As contas que a metrica escolhida permite. Sem metrica escolhida ainda,
     * mostram-se as cinco.
     *
     * @return array<string, string>
     */
    private function opcoesDeConta(?string $chave, ?string $metrica): array
    {
        if (str_starts_with($metrica ?? '', 'medida_')) {
            return [MetricaDeRelatorio::MEDIA => 'Média'];
        }

        $aMetrica = $this->dominioDe($chave)?->metricas()[$metrica] ?? null;

        return $aMetrica?->opcoesDeAgregacao() ?? MetricaDeRelatorio::ROTULOS;
    }

    /** A primeira conta que a metrica permite: nos alunos so ha contagem. */
    private function contaPorOmissaoDe(?string $chave, ?string $metrica): string
    {
        if (str_starts_with($metrica ?? '', 'medida_')) {
            return MetricaDeRelatorio::MEDIA;
        }

        $aMetrica = $this->dominioDe($chave)?->metricas()[$metrica] ?? null;

        if ($aMetrica === null) {
            return MetricaDeRelatorio::SOMA;
        }

        return $aMetrica->permite(MetricaDeRelatorio::SOMA)
            ? MetricaDeRelatorio::SOMA
            : ($aMetrica->agregacoes[0] ?? MetricaDeRelatorio::SOMA);
    }

    private function calculosPorLinhaValidos(?string $fonte, array $calculos): array
    {
        $dominio = $this->dominioDe($fonte);
        if ($dominio === null) {
            return [];
        }

        $validos = [];
        foreach (array_slice($calculos, 0, 10) as $calculo) {
            if (! is_array($calculo) || ! is_string($calculo['chave'] ?? null) || ! is_string($calculo['rotulo'] ?? null)
                || blank($calculo['rotulo']) || ! preg_match('/^calculada_[a-f0-9]{32}$/D', $calculo['chave'])) {
                continue;
            }

            try {
                app(ColunasPorLinha::class)->preparar($dominio, $calculo);
                $validos[] = Arr::only($calculo, ['chave', 'rotulo', 'modo', 'campo', 'comparar', 'se_sim', 'se_nao', 'expressao']);
            } catch (FormulaInsegura) {
                continue;
            }
        }

        return $validos;
    }

    /**
     * O estado deste item do repetidor: os campos sao todos irmaos, por isso
     * $get('campo') chega a todos de qualquer ponto dentro do item.
     *
     * @return array<string, mixed>
     */
    private function estadoDoItem(Get $get): array
    {
        return [
            'tipo' => $get('tipo'),
            'titulo' => $get('titulo'),
            'dominio' => $get('dominio'),
            'dimensao' => $get('dimensao'),
            'dimensoes' => $get('dimensoes'),
            'metrica' => $get('metrica'),
            'conta' => $get('conta'),
            'feitio' => $get('feitio'),
            'metrica_secundaria' => $get('metrica_secundaria'),
            'conta_secundaria' => $get('conta_secundaria'),
            'serie_por' => $get('serie_por'),
            'consulta_grafico' => $get('consulta_grafico'),
            'rotulo_da_medida' => $get('rotulo_da_medida'),
            'rotulo_da_segunda_medida' => $get('rotulo_da_segunda_medida'),
            'ordenar_grafico' => $get('ordenar_grafico'),
            'colunas' => $get('colunas'),
            'campos_de_linha' => $get->array('campos_de_linha'),
            'calculos_por_linha' => $get->array('calculos_por_linha'),
            'colunas_de_nomes' => $get('colunas_de_nomes'),
            'colunas_calculadas' => $get('colunas_calculadas'),
            'ordenar_por' => $get('ordenar_por'),
            'ordens' => $get->array('ordens'),
            'agregados' => $get->array('agregados'),
            'sentido' => $get('sentido'),
            'ranking' => $get('ranking'),
            'lugar_dentro_de' => $get('lugar_dentro_de'),
            'ordem_das_colunas' => $get('ordem_das_colunas'),
            'rotulos_das_colunas' => $get->array('rotulos_das_colunas'),
            'restringir_ano' => $get('restringir_ano'),
            'restringir_classe' => $get('restringir_classe'),
            'restringir_turma' => $get('restringir_turma'),
            'restringir_disciplina' => $get('restringir_disciplina'),
            'restringir_professor' => $get('restringir_professor'),
            'restringir_periodo' => $get('restringir_periodo'),
            'so_as_minhas' => $get('so_as_minhas'),
            'filtros_do_bloco' => $get('filtros_do_bloco'),
            'corpo' => $get('corpo'),
        ];
    }

    /**
     * Os filtros e as datas do RELATORIO, lidos de dentro de um item. So para
     * a pre-visualizacao deste passo: o passo 6 le os mesmos campos
     * directamente, que ja esta na raiz.
     *
     * @return array<string, mixed>
     */
    private function estadoDaRaizDesdeOItem(Get $get): array
    {
        return [
            'filtros_relatorio' => $get('../../filtros_relatorio'),
            'filtros_por_dominio' => $get('../../filtros_por_dominio'),
            'datas' => $get('../../datas'),
        ];
    }
}
