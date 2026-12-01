<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Relatorios\Acesso;
use Filament\Relatorios\Motor\Automatica\DefinicoesDaFonte;
use Filament\Relatorios\Motor\Automatica\FontesAutomaticas;
use Filament\Relatorios\Motor\Automatica\LeitorDoRecurso;
use Filament\Relatorios\Motor\RegistoDeDominios;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Illuminate\Contracts\Support\Htmlable;

/**
 * As definicoes dos relatorios de uma empresa: se os ecras do painel servem
 * de fonte, que ecras entram e que colunas ficam de fora. A empresa escolhe
 * dentro do tecto do programador (config relatorios.fonte_automatica), nunca
 * acima dele.
 *
 * Os ecras vao no estado do formulario por indice (f0, f1...): as chaves das
 * fontes (auto:slug) tem dois pontos e barras, que nao servem de caminho.
 */
class DefinicoesDosRelatorios extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'relatorios/definicoes';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var list<array{chave: string, rotulo: string, grupo: string, colunas: array<string, string>, doProgramador: array<string, string>}>|null */
    private ?array $ecras = null;

    public static function canAccess(): bool
    {
        return static::podeDefinir(auth()->user());
    }

    public static function podeDefinir(mixed $quem): bool
    {
        return Acesso::pode($quem, (string) config('relatorios.permissoes.definicoes', 'View:DefinicoesDosRelatorios'));
    }

    public function getTitle(): string|Htmlable
    {
        return 'Definições dos relatórios';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [CentroDeRelatorios::getUrl() => 'Relatórios', 'Definições'];
    }

    public function mount(): void
    {
        $definicoes = app(DefinicoesDaFonte::class);
        $linha = $definicoes->linha();
        $fontes = [];
        $escondidas = [];

        foreach ($this->ecras() as $indice => $ecra) {
            $fontes['f'.$indice] = $definicoes->fonteLigada($ecra['chave']);
            $escondidas['f'.$indice] = array_values(array_intersect(
                $definicoes->colunasEscondidas($ecra['chave']),
                array_keys($ecra['colunas']),
            ));
        }

        $this->form->fill([
            'ligada' => $linha?->fonte_automatica ?? true,
            'fontes' => $fontes,
            'escondidas' => $escondidas,
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $desligadaPeloProgramador = ! app(DefinicoesDaFonte::class)->ligadaPeloProgramador();

        return $schema
            ->statePath('data')
            ->components([
                Callout::make('A fonte automática está desligada neste sistema.')
                    ->description('Foi desligada na configuração do sistema pelo programador. Para a ligar, é preciso pedir à equipa técnica.')
                    ->warning()
                    ->visible($desligadaPeloProgramador),

                Section::make('Fonte automática')
                    ->description('Os ecrãs do painel servem de fonte aos relatórios, com as colunas que cada ecrã mostra.')
                    ->schema([
                        Toggle::make('ligada')
                            ->label('Usar os ecrãs do painel como fontes')
                            ->helperText('Desligado, o assistente só mostra as fontes da casa e os relatórios sobre ecrãs deixam de executar (não se apagam).')
                            ->disabled($desligadaPeloProgramador)
                            ->live(),
                    ]),

                Section::make('Ecrãs')
                    ->description('Escolhe os ecrãs que entram e as colunas que ficam de fora.')
                    ->visible(fn (Get $get): bool => ! $desligadaPeloProgramador && (bool) $get('ligada'))
                    ->schema($this->linhasDosEcras()),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('guardar')
                ->label('Guardar')
                ->color('primary')
                ->visible(fn (): bool => app(DefinicoesDaFonte::class)->ligadaPeloProgramador())
                ->action(fn () => $this->guardar()),
        ];
    }

    /**
     * Grava as escolhas desta empresa. So passa o que o tecto deixa: ecras
     * candidatos e colunas desses ecras; o resto do pedido e ignorado.
     */
    public function guardar(): void
    {
        abort_unless(static::podeDefinir(auth()->user()), 403);

        $definicoes = app(DefinicoesDaFonte::class);

        if (! $definicoes->ligadaPeloProgramador()) {
            return;
        }

        $estado = $this->form->getState();
        // Os ecras e as colunas leem-se do estado cru: com o interruptor geral
        // desligado a seccao dos ecras esta escondida e o getState() salta-a
        // inteira (as escolhas perdiam-se), e as colunas vivem na janela, fora
        // do formulario. Tudo e filtrado pelo tecto abaixo.
        $estado['fontes'] = (array) ($this->data['fontes'] ?? []);
        $estado['escondidas'] = (array) ($this->data['escondidas'] ?? []);
        $desligadas = [];
        $escondidas = [];

        foreach ($this->ecras() as $indice => $ecra) {
            if (! (bool) ($estado['fontes']['f'.$indice] ?? true)) {
                $desligadas[] = $ecra['chave'];
            }

            $marcadas = array_values(array_intersect((array) ($estado['escondidas']['f'.$indice] ?? []), array_keys($ecra['colunas'])));

            if ($marcadas !== []) {
                $escondidas[$ecra['chave']] = $marcadas;
            }
        }

        $definicoes->gravar((bool) ($estado['ligada'] ?? true), $desligadas, $escondidas, auth()->user());
        app(RegistoDeDominios::class)->esquecer();

        Notification::make()->title('Definições guardadas')->success()->send();
    }

    /** @return list<Component> */
    private function linhasDosEcras(): array
    {
        $linhas = [
            Grid::make(12)->schema([
                Text::make('Ecrã')->weight(FontWeight::SemiBold)->columnSpan(3),
                Text::make('Colunas no relatório')->weight(FontWeight::SemiBold)->columnSpan(2),
                Text::make('Colunas escondidas')->weight(FontWeight::SemiBold)->columnSpan(4),
                Text::make('Entra')->weight(FontWeight::SemiBold)->columnSpan(1),
                Text::make('')->columnSpan(2),
            ]),
        ];

        $grupoAnterior = null;

        foreach ($this->ecras() as $indice => $ecra) {
            if ($ecra['grupo'] !== $grupoAnterior) {
                $linhas[] = Text::make($ecra['grupo'])->color('gray')->weight(FontWeight::Medium);
                $grupoAnterior = $ecra['grupo'];
            }

            $linhas[] = $this->linhaDoEcra($indice, $ecra);
        }

        if (count($linhas) === 1) {
            $linhas[] = Text::make('Nenhum ecrã do painel serve de fonte.')->color('gray');
        }

        return $linhas;
    }

    /** @param  array{chave: string, rotulo: string, grupo: string, colunas: array<string, string>, doProgramador: array<string, string>}  $ecra */
    private function linhaDoEcra(int $indice, array $ecra): Grid
    {
        $f = 'f'.$indice;

        return Grid::make(12)->schema([
            Text::make($ecra['rotulo'])->columnSpan(3),

            Text::make(fn (Get $get): string => (string) (count($ecra['colunas']) - count(array_intersect((array) $get('escondidas.'.$f), array_keys($ecra['colunas'])))))
                ->columnSpan(2),

            Flex::make(fn (Get $get): array => $this->etiquetasDasEscondidas($ecra, (array) $get('escondidas.'.$f)))
                ->columnSpan(4),

            Toggle::make('fontes.'.$f)
                ->hiddenLabel()
                ->columnSpan(1),

            Actions::make([
                Action::make('esconder_'.$f)
                    ->label('Esconder colunas')
                    ->size('sm')
                    ->color('gray')
                    ->modalHeading('Esconder colunas de '.$ecra['rotulo'])
                    ->modalDescription('As colunas marcadas não aparecem nas categorias, nas medidas, nos filtros nem no detalhe dos relatórios.')
                    ->modalSubmitActionLabel('Guardar')
                    ->fillForm(fn (): array => ['colunas' => (array) data_get($this->data, 'escondidas.'.$f, [])])
                    ->schema([
                        CheckboxList::make('colunas')
                            ->hiddenLabel()
                            ->options($ecra['colunas'])
                            ->columns(2),
                        Text::make('Escondidas pelo programador, não se mostram daqui: '.implode(', ', $ecra['doProgramador']).'.')
                            ->color('gray')
                            ->visible($ecra['doProgramador'] !== []),
                    ])
                    ->action(function (array $data) use ($f): void {
                        $this->data['escondidas'][$f] = array_values((array) ($data['colunas'] ?? []));
                        $this->guardar();
                    }),
            ])->key('accoes_'.$f)->columnSpan(2),
        ]);
    }

    /**
     * As escondidas pela empresa (amarelas) e as do programador (cinzentas).
     *
     * @param  array{colunas: array<string, string>, doProgramador: array<string, string>}  $ecra
     * @param  list<string>  $marcadas
     * @return list<Text>
     */
    private function etiquetasDasEscondidas(array $ecra, array $marcadas): array
    {
        $etiquetas = [];

        foreach (array_intersect_key($ecra['colunas'], array_flip($marcadas)) as $rotulo) {
            $etiquetas[] = Text::make($rotulo)->badge()->color('warning');
        }

        foreach ($ecra['doProgramador'] as $rotulo) {
            $etiquetas[] = Text::make($rotulo.' (pelo programador)')->badge()->color('gray');
        }

        if ($etiquetas === []) {
            $etiquetas[] = Text::make('nenhuma')->color('gray');
        }

        return $etiquetas;
    }

    /**
     * Os ecras que o tecto deixa, pela ordem do menu, com as colunas que a
     * empresa pode esconder e as que o programador ja escondeu.
     *
     * @return list<array{chave: string, rotulo: string, grupo: string, colunas: array<string, string>, doProgramador: array<string, string>}>
     */
    private function ecras(): array
    {
        if ($this->ecras !== null) {
            return $this->ecras;
        }

        $fontes = app(FontesAutomaticas::class);
        $leitor = app(LeitorDoRecurso::class);
        $ecras = [];

        foreach (FontesAutomaticas::pelaOrdemDoMenu($fontes->candidatas()) as $fonte) {
            $colunas = [];

            foreach ($fonte->colunas() as $coluna) {
                $colunas[$coluna->nome] = $coluna->rotulo;
            }

            $doProgramador = [];
            $todas = $leitor->colunas($fonte->recurso()) ?? [];
            $escondidasNoConfig = $fontes->colunasEscondidas($fonte->modelo());

            foreach ($todas as $coluna) {
                if (in_array($coluna->nome, $escondidasNoConfig, true)) {
                    $doProgramador[$coluna->nome] = $coluna->rotulo;
                }
            }

            $ecras[] = [
                'chave' => $fonte->chave(),
                'rotulo' => $fonte->rotulo(),
                'grupo' => $fonte->grupoParaMostrar(),
                'colunas' => $colunas,
                'doProgramador' => $doProgramador,
            ];
        }

        return $this->ecras = $ecras;
    }
}
