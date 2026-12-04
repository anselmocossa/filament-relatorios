<?php

declare(strict_types=1);

namespace Filament\Reports\Pages\Relatorios\Centro;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Reports\Acesso;
use Filament\Reports\Enums\DisponibilidadeRelatorio;
use Filament\Reports\Enums\TipoRelatorio;
use Filament\Reports\Models\BlocoDeRelatorio;
use Filament\Reports\Models\Relatorio;
use Filament\Reports\Motor\Automatica\FonteAutomatica;
use Filament\Reports\Motor\Automatica\FontesAutomaticas;
use Filament\Reports\Motor\DefinicaoDeDominio;
use Filament\Reports\Pages\Relatorios\AssistenteDeRelatorio;
use Filament\Reports\Pages\Relatorios\Concerns\AutorizaLinhaDeRelatorio;
use Filament\Reports\Pages\Relatorios\VerRelatorio;
use Filament\Reports\Textos;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * A tabela do centro de relatorios. Componente Livewire a parte, nunca a
 * propria Page, pela razao de sempre nesta casa: uma Page com HasTable
 * entrega os modais a vista da tabela e as accoes do cabecalho ficam sem
 * modal.
 *
 * "Todos", "Os meus" e "Da escola" sao um FILTRO do Filament, nao accoes de
 * cabecalho a mudar uma propriedade: a tabela guarda os registos por um
 * conjunto de estado que nao inclui propriedades avulsas do componente, e
 * mudar uma por fora nunca invalida essa memoria. Foi o erro pago no store.
 * A lista abre em "Todos": os meus e os publicados da escola.
 *
 * O portao linha a linha aplica-se sempre, nas duas vistas: um relatorio com
 * um bloco de dominio nao autorizado nunca chega a esta tabela.
 */
class TabelaDoCentro extends Component implements HasActions, HasSchemas, HasTable
{
    use AutorizaLinhaDeRelatorio;
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public const TODOS = 'todos';

    public const MEUS = 'meus';

    public const DA_ESCOLA = 'escola';

    /** Caracteres da descricao que cabem por baixo do nome. */
    public const DESCRICAO_CURTA = 80;

    /** @var view-string */
    protected string $view = 'filament-panels::resources.relation-manager';

    public function render(): View
    {
        return view($this->view);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->consultaBase())
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('nome')
                    ->label('Nome')
                    ->searchable()
                    // A descricao corta numa linha curta; a inteira fica na dica.
                    ->description(fn (Relatorio $record): ?string => $record->eRascunho()
                        ? 'Rascunho'
                        : (blank($record->descricao) ? null : Str::limit((string) $record->descricao, self::DESCRICAO_CURTA)))
                    ->tooltip(fn (Relatorio $record): ?string => mb_strlen((string) $record->descricao) > self::DESCRICAO_CURTA
                        ? (string) $record->descricao
                        : null)
                    // Parte a linha: sem isto o nome e a descricao empurram as
                    // accoes (Abrir, Editar) para fora do contentor do painel.
                    ->wrap()
                    ->weight('medium'),

                TextColumn::make('dominios')
                    ->label('Dados')
                    ->state(fn (Relatorio $record): array => $this->dominiosDoRelatorio($record))
                    ->formatStateUsing(fn (string $state): string => $this->rotuloDaFonte($state))
                    ->badge()
                    ->color(fn (string $state): string => $this->registo()->desligada($state) ? 'warning' : 'gray')
                    ->tooltip(fn (Relatorio $record): ?string => $this->avisoDeFonteDesligada($record))
                    ->separator(','),

                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge(),

                TextColumn::make('disponibilidade')
                    ->label('Quem vê')
                    ->badge(),

                TextColumn::make('autor.name')
                    ->label('Autor')
                    ->placeholder('sem dados')
                    ->searchable(),

                TextColumn::make('updated_at')
                    ->label('Modificado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                Filter::make('vista')
                    ->label('Ver')
                    ->schema([
                        Radio::make('valor')
                            ->hiddenLabel()
                            ->options([
                                self::TODOS => 'Todos',
                                self::MEUS => 'Os meus',
                                self::DA_ESCOLA => 'Da '.Textos::empresa(),
                            ])
                            ->default(self::TODOS)
                            ->inline()
                            ->live(),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $this->aplicarVista($query, (string) ($data['valor'] ?? self::TODOS)))
                    ->indicateUsing(fn (array $data): ?string => match ($data['valor'] ?? self::TODOS) {
                        self::MEUS => 'Os meus',
                        self::DA_ESCOLA => 'Da '.Textos::empresa(),
                        default => null,
                    }),

                SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(TipoRelatorio::class)
                    ->multiple()
                    ->searchable()
                    ->placeholder('Todos'),

                SelectFilter::make('dominio')
                    ->label('Dados')
                    ->options(fn (): array => $this->opcoesDeDominio())
                    ->multiple()
                    ->searchable()
                    ->placeholder('Todos')
                    ->query(function (Builder $query, array $data): Builder {
                        $valores = (array) ($data['values'] ?? []);

                        if ($valores === []) {
                            return $query;
                        }

                        return $query->whereHas('blocos', fn (Builder $b): Builder => $b->whereIn('dominio', $valores));
                    }),

                SelectFilter::make('criado_por')
                    ->label('Autor')
                    ->options(fn (): array => $this->opcoesDeAutor())
                    ->multiple()
                    ->searchable()
                    ->placeholder('Todos'),
            ], layout: FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(4)
            ->filtersTriggerAction(fn (Action $action): Action => $action->label('Filtrar'))
            ->recordActions([
                $this->accaoDeAbrir(),
                $this->accaoDeEditar(),
                ActionGroup::make([
                    $this->accaoDeDuplicar(),
                    $this->accaoDeApagar(),
                ]),
            ])
            ->emptyStateHeading('Sem relatórios ainda')
            ->emptyStateDescription('Faz o primeiro a partir de «Novo relatório».')
            ->emptyStateIcon('heroicon-o-chart-bar-square');
    }

    /**
     * A base e sempre a escola mais o portao linha a linha; a vista
     * escolhida acrescenta-se por cima, pelo proprio filtro.
     */
    protected function consultaBase(): Builder
    {
        $consulta = Relatorio::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $this->empresa())
            ->with(['blocos', 'autor']);

        $consulta = $this->filtrarPorDominios($consulta);

        return $this->filtrarPorPapeis($consulta, auth()->user());
    }

    protected function aplicarVista(Builder $consulta, string $valor): Builder
    {
        $quem = auth()->user();

        if ($valor === self::MEUS) {
            return $consulta->where('criado_por', $quem?->getAuthIdentifier());
        }

        if ($valor === self::DA_ESCOLA) {
            return $this->soDaEscola($consulta, $quem);
        }

        return $consulta->where(function (Builder $q) use ($quem): void {
            $q->where('criado_por', $quem?->getAuthIdentifier())
                ->orWhere(fn (Builder $partilha): Builder => $this->soDaEscola($partilha, $quem));
        });
    }

    /** Publicados da escola, e os rascunhos partilhados de quem está a ver. */
    protected function soDaEscola(Builder $consulta, mixed $quem): Builder
    {
        $partilhadas = collect(Relatorio::disponibilidadesPartilhadas())
            ->map(fn (DisponibilidadeRelatorio $d): string => $d->value)
            ->all();

        return $consulta->whereIn('disponibilidade', $partilhadas)
            ->where(function (Builder $q) use ($quem): void {
                $q->where('estado', Relatorio::PUBLICADO)
                    ->orWhere('criado_por', $quem?->getAuthIdentifier());
            });
    }

    /** @return array<string, string> */
    protected function opcoesDeDominio(): array
    {
        return $this->registo()->todos()
            ->mapWithKeys(fn (DefinicaoDeDominio $d): array => [$d->chave() => $d->rotulo()])
            ->all();
    }

    /**
     * Os autores dos relatorios pelo nome que o modelo da. Le-se o atributo e nao
     * a coluna: ha projectos sem coluna name (nome e apelido em colunas proprias,
     * com um acessor getNameAttribute), e ai um ORDER BY name rebentava o centro.
     *
     * @return array<string, string>
     */
    protected function opcoesDeAutor(): array
    {
        $ids = $this->consultaBase()
            ->whereNotNull('criado_por')
            ->distinct()
            ->pluck('criado_por');

        if ($ids->isEmpty()) {
            return [];
        }

        return Acesso::modeloDoUtilizador()::query()
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn (Model $autor): array => [(string) $autor->getKey() => (string) ($autor->getAttribute('name') ?? $autor->getKey())])
            ->sort(fn (string $a, string $b): int => strnatcasecmp($a, $b))
            ->all();
    }

    protected function accaoDeAbrir(): Action
    {
        return Action::make('abrir')
            ->label('Abrir')
            ->color('primary')
            ->icon('heroicon-o-play')
            ->visible(fn (Relatorio $record): bool => $this->fontesDesligadasDe($record) === [])
            ->url(fn (Relatorio $record): string => VerRelatorio::getUrl(['relatorio' => $record->getKey()]));
    }

    /** O rotulo da fonte; a automatica desligada leva o aviso no proprio rotulo. */
    protected function rotuloDaFonte(string $chave): string
    {
        $fonte = $this->registo()->encontrar($chave);

        if ($fonte !== null) {
            return $fonte->rotulo();
        }

        $recurso = app(FontesAutomaticas::class)->recursoDaChave($chave);

        if ($recurso === null) {
            return $chave;
        }

        return (new FonteAutomatica($recurso, []))->rotulo().': fonte desligada';
    }

    protected function avisoDeFonteDesligada(Relatorio $relatorio): ?string
    {
        $desligadas = $this->fontesDesligadasDe($relatorio);

        if ($desligadas === []) {
            return null;
        }

        $ecras = array_map(fn (string $chave): string => str_replace(': fonte desligada', '', $this->rotuloDaFonte($chave)), $desligadas);

        return 'O ecrã '.implode(', ', $ecras).' foi desligado nas Definições dos relatórios. O relatório não executa até se ligar de novo.';
    }

    /**
     * Visivel a quem o fez OU a quem gere relatorios; nunca ligado a
     * disponibilidade. Com a fonte desligada nao se edita: o assistente nao
     * mostra a fonte e gravar estragava o bloco. Apagar continua.
     */
    protected function accaoDeEditar(): Action
    {
        return Action::make('editar')
            ->label('Editar')
            ->color('gray')
            ->icon('heroicon-o-pencil-square')
            ->visible(fn (Relatorio $record): bool => $this->podeEditarRelatorio($record, auth()->user())
                && $this->fontesDesligadasDe($record) === [])
            ->url(fn (Relatorio $record): string => AssistenteDeRelatorio::getUrl(['relatorio' => $record->getKey()]));
    }

    /**
     * Duplicar faz uma copia inteira, com os blocos, como rascunho novo e
     * sempre PRIVADO, mesmo que o original fosse da escola: uma copia acabada
     * de nascer nao deve aparecer aos colegas antes de ser revista. E fica de
     * quem duplica, nao do dono original.
     */
    protected function accaoDeDuplicar(): Action
    {
        return Action::make('duplicar')
            ->label('Duplicar')
            ->color('gray')
            ->icon('heroicon-o-document-duplicate')
            ->visible(fn (Relatorio $record): bool => $this->podeEditarRelatorio($record, auth()->user())
                && $this->fontesDesligadasDe($record) === [])
            ->action(function (Relatorio $record): void {
                $copia = $this->duplicar($record);

                Notification::make()
                    ->title('Relatório duplicado')
                    ->body('«'.$copia->nome.'» ficou como rascunho e vai abrir para edição.')
                    ->success()
                    ->send();

                $this->redirect(AssistenteDeRelatorio::getUrl(['relatorio' => $copia->getKey()]));
            });
    }

    protected function duplicar(Relatorio $original): Relatorio
    {
        $quem = auth()->user();

        return DB::transaction(function () use ($original, $quem): Relatorio {
            $copia = Relatorio::create([
                'tenant_id' => $original->tenant_id,
                'criado_por' => $quem?->getAuthIdentifier() ?? $original->criado_por,
                'nome' => 'Cópia de '.$original->nome,
                'descricao' => $original->descricao,
                'tipo' => $original->tipo,
                'disponibilidade' => DisponibilidadeRelatorio::Privado,
                'estado' => Relatorio::RASCUNHO,
                'filtros' => $original->filtros,
                'datas' => $original->datas,
            ]);

            foreach ($original->blocos as $bloco) {
                BlocoDeRelatorio::create([
                    'tenant_id' => $original->tenant_id,
                    'relatorio_id' => $copia->getKey(),
                    'ordem' => $bloco->ordem,
                    'tipo' => $bloco->tipo,
                    'dominio' => $bloco->dominio,
                    'titulo' => $bloco->titulo,
                    'config' => $bloco->config,
                    'filtros' => $bloco->filtros,
                    'colunas_do_detalhe' => $bloco->colunas_do_detalhe,
                ]);
            }

            return $copia;
        });
    }

    protected function accaoDeApagar(): Action
    {
        return Action::make('apagar')
            ->label('Apagar')
            ->color('danger')
            ->icon('heroicon-o-trash')
            ->requiresConfirmation()
            ->modalDescription('Esta acção não se desfaz.')
            ->visible(fn (Relatorio $record): bool => $this->podeEditarRelatorio($record, auth()->user()))
            ->action(function (Relatorio $record): void {
                $record->delete();

                Notification::make()->title('Relatório apagado')->success()->send();
            });
    }
}
