<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios;

use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Filament\Relatorios\Enums\TipoBlocoRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Models\BlocoDeRelatorio;
use Filament\Relatorios\Models\Relatorio;
use Filament\Relatorios\Motor\ResolucaoDePeriodos;
use Filament\Relatorios\Pages\CentroDeRelatorios;
use Filament\Relatorios\Pages\Relatorios\Concerns\AutorizaLinhaDeRelatorio;
use Filament\Relatorios\Pages\Relatorios\Concerns\CalculaGrelhaDeBlocos;
use Filament\Relatorios\Pages\Relatorios\Ver\TabelaDeAgendamentos;
use Filament\Relatorios\Pages\Relatorios\Ver\TabelaDeCorridas;
use Filament\Relatorios\Pages\Relatorios\Ver\TabelaDoDetalhe;
use Filament\Relatorios\Pages\Relatorios\Ver\TabelaDoDetalheDoBloco;
use Filament\Relatorios\Servicos\ServicoDeCorridas;
use Filament\Relatorios\Widgets\GraficoDoRelatorio;
use Filament\Relatorios\Widgets\IndicadorDoRelatorio;
use Filament\Relatorios\Widgets\TabelaDoRelatorio;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * A pagina de um relatorio: o cabecalho, o painel de datas quando o relatorio
 * pergunta o periodo ao executar, a grelha dos blocos com os widgets, o
 * detalhe, as execucoes e os agendamentos.
 *
 * SEM HasTable propria: cada tabela vive num componente a parte, pelo gotcha
 * de sempre dos modais.
 *
 * A permissao linha a linha verifica-se no mount(): 404 quando o relatorio
 * nao existe ou nao e desta escola, 403 quando existe mas esta conta nao o
 * pode ver. Nunca se confia que o centro ja filtrou a lista.
 *
 * A rota limita o id a UUID: sem isso, /relatorios/assistente (a rota do
 * assistente, com parametro opcional) e /relatorios/{relatorio} tem os dois
 * dois segmentos e colidiam por ordem de registo.
 */
class VerRelatorio extends Page implements HasForms
{
    use AutorizaLinhaDeRelatorio;
    use CalculaGrelhaDeBlocos;
    use InteractsWithForms;

    protected static ?string $slug = 'relatorios/{relatorio}';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public ?Relatorio $registo = null;

    public ?string $blocoDoDetalhe = null;

    public ?string $categoriaDoDetalhe = null;

    /**
     * Sobe a cada «Actualizar»: muda a chave de cada widget embutido, o que
     * obriga o Livewire a montar instancias NOVAS em vez de reaproveitar o
     * que ja calculou. E a unica forma fiavel de forcar mesmo um refresco em
     * widgets preguicosos.
     */
    public int $refrescar = 0;

    public function mount(string $relatorio): void
    {
        $registo = Relatorio::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $this->empresa())
            ->with(['blocos', 'autor'])
            ->find($relatorio);

        if ($registo === null) {
            abort(404);
        }

        if ($this->fontesDesligadasDe($registo) !== [] && in_array($this->fontesDesligadasDe($registo)[0], $this->registo()->chavesNaLista(), true)) {
            Notification::make()
                ->title('A fonte deste relatório está desligada')
                ->body('O ecrã de onde vêm os dados foi desligado nas Definições dos relatórios. O relatório volta a abrir quando se ligar de novo.')
                ->warning()
                ->send();

            $this->redirect(CentroDeRelatorios::getUrl());

            return;
        }

        if (! $this->podeVerRelatorio($registo, auth()->user())) {
            abort(403, 'Sem acesso a este relatório.');
        }

        $this->registo = $registo;
        $this->data = ['de' => null, 'ate' => null];

        if ($registo->eRascunho()) {
            Notification::make()
                ->title('Este relatório é um rascunho')
                ->body('Só tu e quem gere relatórios o vêem: ainda não foi publicado.')
                ->warning()
                ->send();
        }

        $bloco = request()->query('bloco');
        $categoria = request()->query('categoria');

        if (is_string($bloco) && is_string($categoria)) {
            $linha = $registo->blocos->firstWhere('id', $bloco);

            if ($linha !== null && $this->blocoTemDetalhe($linha)) {
                $this->blocoDoDetalhe = $bloco;
                $this->categoriaDoDetalhe = $categoria;
            }
        }
    }

    /** Limita o id a UUID, para nunca colidir com a rota do assistente. */
    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        Route::get(static::getRoutePath($panel), static::class)
            ->middleware(static::getRouteMiddleware($panel))
            ->withoutMiddleware(static::getWithoutRouteMiddleware($panel))
            ->where('relatorio', '[0-9a-fA-F-]{36}')
            ->name(static::getRelativeRouteName($panel));
    }

    /**
     * O registo so existe depois do mount(), mas o Shield chama getTitle()
     * numa instancia crua para rotular a permissao: sem esta guarda a
     * derivacao das permissoes rebentava.
     */
    public function getTitle(): string|Htmlable
    {
        return $this->registo?->nome ?? 'Relatório';
    }

    /** @return array<int|string, string> */
    public function getBreadcrumbs(): array
    {
        $migalhas = [CentroDeRelatorios::getUrl() => 'Centro de relatórios'];

        if ($this->blocoDoDetalhe !== null && $this->registo !== null) {
            $migalhas[static::getUrl(['relatorio' => $this->registo->getKey()])] = $this->registo->nome;
            $migalhas[] = 'Detalhe';

            return $migalhas;
        }

        $migalhas[] = $this->registo?->nome ?? 'Relatório';

        return $migalhas;
    }

    /** A mesma pergunta base do centro; o fino, por relatorio, e no mount(). */
    public static function canAccess(): bool
    {
        return CentroDeRelatorios::canAccess();
    }

    protected function podeEditar(): bool
    {
        return $this->registo !== null && $this->podeEditarRelatorio($this->registo, auth()->user());
    }

    protected function perguntaOPeriodo(): bool
    {
        return ($this->registo->datas['periodo'] ?? null) === ResolucaoDePeriodos::PERGUNTAR;
    }

    protected function periodoRespondido(): bool
    {
        return ! $this->perguntaOPeriodo() || (filled($this->data['de'] ?? null) && filled($this->data['ate'] ?? null));
    }

    protected function blocoTemDetalhe(BlocoDeRelatorio $bloco): bool
    {
        return $bloco->tipo === TipoBlocoRelatorio::Tabela
            && filled($bloco->config['dimensao'] ?? null)
            && filled($bloco->colunas_do_detalhe ?? []);
    }

    // ------------------------------------------------------------------
    // Cabecalho
    // ------------------------------------------------------------------

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        if ($this->blocoDoDetalhe !== null) {
            return [
                Action::make('voltar')
                    ->label('Voltar ao relatório')
                    ->color('gray')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->url(fn (): string => static::getUrl(['relatorio' => $this->registo->getKey()])),
            ];
        }

        return [
            $this->accaoDeExportar(),

            Action::make('editar')
                ->label('Editar')
                ->color('gray')
                ->icon('heroicon-o-pencil-square')
                ->visible(fn (): bool => $this->podeEditar())
                ->url(fn (): string => AssistenteDeRelatorio::getUrl(['relatorio' => $this->registo->getKey()])),

            Action::make('actualizar')
                ->label('Actualizar')
                ->color('gray')
                ->icon('heroicon-o-arrow-path')
                ->action(function (): void {
                    $this->refrescar++;
                }),
        ];
    }

    /**
     * Uma accao "Exportar" com um modal pequeno a perguntar o formato: um
     * grupo de accoes nesta versao do Filament nao tem rotulo, so icone, e no
     * cabecalho ficava sem texto.
     */
    protected function accaoDeExportar(): Action
    {
        return Action::make('exportar')
            ->label('Exportar')
            ->color('primary')
            ->icon('heroicon-o-arrow-down-tray')
            ->modalHeading('Exportar o relatório')
            ->modalSubmitActionLabel('Exportar')
            ->schema([
                Radio::make('formato')
                    ->label('Formato')
                    ->options(['pdf' => 'PDF', 'xlsx' => 'Excel'])
                    ->default('pdf')
                    ->inline()
                    ->required(),
            ])
            ->action(function (array $data): void {
                $this->lancarExportacao((string) ($data['formato'] ?? 'pdf'));
            });
    }

    /**
     * Quando o relatorio pergunta o periodo, a exportacao leva o intervalo
     * desta visita, porque o relatorio gravado nunca tem o de e o ate. Sem
     * intervalo, nem chega a lancar: seria uma exportacao sem filtro nenhum.
     */
    protected function lancarExportacao(string $formato): void
    {
        $opcoes = null;

        if ($this->perguntaOPeriodo()) {
            if (! $this->periodoRespondido()) {
                Notification::make()
                    ->title('Escolhe o intervalo de datas')
                    ->body('Este relatório pede um intervalo antes de correr: preenche o «De» e o «Até» acima e exporta outra vez.')
                    ->warning()
                    ->send();

                return;
            }

            $opcoes = [
                'de' => $this->data['de'] ?? null,
                'ate' => $this->data['ate'] ?? null,
            ];
        }

        try {
            app(ServicoDeCorridas::class)->lancar(
                $this->registo,
                $formato,
                auth()->id() !== null ? (int) auth()->id() : null,
                $opcoes,
            );
        } catch (Throwable $e) {
            Notification::make()
                ->title('Não foi possível lançar a exportação')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('Exportação na fila')
            ->body('Acompanha e descarrega o ficheiro em «Execuções», mais abaixo.')
            ->success()
            ->send();
    }

    // ------------------------------------------------------------------
    // Corpo
    // ------------------------------------------------------------------

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components(array_values(array_filter([
                $this->seccaoDoCabecalho(),
                $this->blocoDoDetalhe !== null ? $this->seccaoDoDetalhe() : null,
                $this->blocoDoDetalhe === null ? $this->seccaoDoPeriodo() : null,
                ...($this->blocoDoDetalhe === null ? $this->grelhasDosBlocos() : []),
                $this->blocoDoDetalhe === null ? $this->seccaoDasExecucoes() : null,
                ($this->blocoDoDetalhe === null && $this->podeGerirRelatorios()) ? $this->seccaoDosAgendamentos() : null,
            ])));
    }

    protected function seccaoDoCabecalho(): Section
    {
        $dominios = $this->dominiosDoRelatorio($this->registo);
        $rotulos = $dominios === []
            ? ['sem dados']
            : collect($dominios)->map(fn (string $d): string => $this->registo()->encontrar($d)?->rotulo() ?? $d)->all();

        return Section::make($this->registo->nome)
            ->description($this->registo->descricao)
            ->columnSpanFull()
            ->columns(3)
            ->schema([
                TextEntry::make('tipo')
                    ->label('Tipo')
                    ->state(fn (): string => $this->registo->tipo->getLabel())
                    ->badge(),

                TextEntry::make('dominios')
                    ->label('Dados')
                    ->state($rotulos)
                    ->badge()
                    ->color('gray'),

                TextEntry::make('autor')
                    ->label('Autor')
                    ->state(fn (): string => $this->registo->autor?->name ?? 'sem dados'),
            ]);
    }

    /** Sem intervalo, os blocos nem chegam a desenhar; com ele, vale para todos. */
    protected function seccaoDoPeriodo(): ?Section
    {
        if (! $this->perguntaOPeriodo()) {
            return null;
        }

        return Section::make('Intervalo de datas')
            ->description('Este relatório pede um intervalo de datas antes de correr.')
            ->icon('heroicon-o-calendar-days')
            ->columnSpanFull()
            ->collapsible()
            ->collapsed(fn (): bool => $this->periodoRespondido())
            ->schema([
                Grid::make(2)->schema([
                    DatePicker::make('de')
                        ->label('De')
                        ->native(false)
                        ->live()
                        ->required(),

                    DatePicker::make('ate')
                        ->label('Até')
                        ->native(false)
                        ->live()
                        ->afterOrEqual('de')
                        ->required(),
                ]),
            ]);
    }

    /** @return list<Grid> */
    protected function grelhasDosBlocos(): array
    {
        if (! $this->periodoRespondido()) {
            return [];
        }

        $blocos = $this->blocosDesenhaveis();

        if ($this->registo->tipo === TipoRelatorio::Historia) {
            $componentes = $blocos
                ->flatMap(fn (BlocoDeRelatorio $bloco): array => $this->componentesDoBloco($bloco, linhaInteira: true))
                ->all();

            return [Grid::make(1)->columnSpanFull()->schema($componentes)];
        }

        $disposicao = static::disposicaoDosBlocos(
            $blocos->map(fn (BlocoDeRelatorio $b): bool => $b->tipo === TipoBlocoRelatorio::Numero)->all(),
            $blocos->map(fn (BlocoDeRelatorio $b): bool => in_array($b->tipo, [TipoBlocoRelatorio::Tabela, TipoBlocoRelatorio::Texto], true))->all(),
        );

        $grelhas = [];

        if ($disposicao['numerosOrdem'] !== []) {
            $componentes = collect($disposicao['numerosOrdem'])
                ->flatMap(fn (int $indice): array => $this->componentesDoBloco($blocos[$indice], linhaInteira: false))
                ->all();

            $grelhas[] = Grid::make($disposicao['colunasDosNumeros'])->columnSpanFull()->schema($componentes);
        }

        if ($disposicao['restoOrdem'] !== []) {
            $componentes = collect($disposicao['restoOrdem'])
                ->flatMap(fn (int $indice): array => $this->componentesDoBloco($blocos[$indice], $disposicao['restoLarguras'][$indice] === 2))
                ->all();

            $grelhas[] = Grid::make(2)->columnSpanFull()->schema($componentes);
        }

        return $grelhas;
    }

    /** @return Collection<int, BlocoDeRelatorio> */
    protected function blocosDesenhaveis(): Collection
    {
        return $this->registo->blocos
            ->sortBy('ordem')
            ->values()
            ->filter(fn (BlocoDeRelatorio $bloco): bool => $bloco->tipo === TipoBlocoRelatorio::Texto || filled($bloco->dominio))
            ->values();
    }

    /** @return list<Component> */
    protected function componentesDoBloco(BlocoDeRelatorio $bloco, bool $linhaInteira): array
    {
        if ($bloco->tipo === TipoBlocoRelatorio::Texto) {
            $seccao = Section::make($bloco->titulo ?? 'Texto')
                ->icon('heroicon-o-document-text')
                ->schema([Text::make((string) ($bloco->config['corpo'] ?? 'sem dados'))]);

            return [$linhaInteira ? $seccao->columnSpanFull() : $seccao->columnSpan(1)];
        }

        $widget = Livewire::make($this->widgetDoTipo($bloco->tipo), $this->propriedadesDoWidget($bloco))
            ->key("bloco-{$bloco->getKey()}-{$this->refrescar}");
        $widget = $linhaInteira ? $widget->columnSpanFull() : $widget->columnSpan(1);

        if (! $this->blocoTemDetalhe($bloco)) {
            return [$widget];
        }

        return [
            $widget,
            Section::make('Ver detalhe por linha')
                ->icon('heroicon-o-magnifying-glass-plus')
                ->collapsible()
                ->collapsed()
                ->columnSpanFull()
                ->schema([
                    EmbeddedTable::make(TabelaDoDetalheDoBloco::class, [
                        'bloco' => $bloco->getKey(),
                        'relatorio' => $this->registo->getKey(),
                        'de' => $this->data['de'] ?? null,
                        'ate' => $this->data['ate'] ?? null,
                    ])->key("detalhe-{$bloco->getKey()}-{$this->refrescar}"),
                ]),
        ];
    }

    /** @return class-string */
    protected function widgetDoTipo(TipoBlocoRelatorio $tipo): string
    {
        return match ($tipo) {
            TipoBlocoRelatorio::Tabela => TabelaDoRelatorio::class,
            TipoBlocoRelatorio::Numero => IndicadorDoRelatorio::class,
            default => GraficoDoRelatorio::class,
        };
    }

    /**
     * Sem perguntar o periodo, passa-se o bloco tal e qual, que o widget le as
     * datas do relatorio. A perguntar, monta-se a configuracao inteira a
     * partir do MESMO bloco gravado, so com o de e o ate desta visita: sem
     * isto, um relatorio que pergunta nunca teria intervalo nenhum.
     *
     * @return array<string, mixed>
     */
    protected function propriedadesDoWidget(BlocoDeRelatorio $bloco): array
    {
        if (! $this->perguntaOPeriodo()) {
            return ['bloco' => $bloco->getKey()];
        }

        $datas = (array) ($this->registo->datas ?? []);
        $datas['de'] = $this->data['de'] ?? null;
        $datas['ate'] = $this->data['ate'] ?? null;

        return [
            'configuracao' => [
                'dominio' => $bloco->dominio,
                'tipo' => $bloco->tipo->value,
                'titulo' => $bloco->titulo,
                'config' => $bloco->config ?? [],
                'filtros' => $bloco->filtros ?? [],
                'filtros_relatorio' => $this->registo->filtros ?? [],
                'datas' => $datas,
                'limite' => 500,
            ],
        ];
    }

    protected function seccaoDoDetalhe(): Section
    {
        $bloco = $this->registo->blocos->firstWhere('id', $this->blocoDoDetalhe);

        return Section::make('Detalhe de '.($bloco?->titulo ?? 'bloco'))
            ->description('Categoria: '.$this->categoriaDoDetalhe)
            ->icon('heroicon-o-magnifying-glass-plus')
            ->columnSpanFull()
            ->schema([
                EmbeddedTable::make(TabelaDoDetalhe::class, [
                    'relatorio' => $this->registo->getKey(),
                    'bloco' => (string) $this->blocoDoDetalhe,
                    'categoria' => (string) $this->categoriaDoDetalhe,
                    'de' => $this->data['de'] ?? null,
                    'ate' => $this->data['ate'] ?? null,
                ])->key('detalhe-da-categoria-'.md5($this->blocoDoDetalhe.'|'.$this->categoriaDoDetalhe)),
            ]);
    }

    /**
     * Cada tabela embutida leva a sua chave: sem ela o Livewire casa os filhos
     * pela ordem e, quando a pagina se redesenha (uma exportacao, por exemplo),
     * troca as Execucoes com os Agendamentos.
     */
    protected function seccaoDasExecucoes(): Section
    {
        return Section::make('Execuções')
            ->icon('heroicon-o-queue-list')
            ->columnSpanFull()
            ->collapsible()
            ->schema([
                EmbeddedTable::make(TabelaDeCorridas::class, ['relatorio' => $this->registo->getKey()])
                    ->key("execucoes-{$this->registo->getKey()}"),
            ]);
    }

    protected function seccaoDosAgendamentos(): Section
    {
        return Section::make('Agendamentos')
            ->icon('heroicon-o-calendar-days')
            ->columnSpanFull()
            ->collapsible()
            ->collapsed()
            ->schema([
                EmbeddedTable::make(TabelaDeAgendamentos::class, ['relatorio' => $this->registo->getKey()])
                    ->key("agendamentos-{$this->registo->getKey()}"),
            ]);
    }
}
