<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios;

use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Relatorios\Acesso;
use Filament\Relatorios\Enums\DisponibilidadeRelatorio;
use Filament\Relatorios\Enums\TipoBlocoRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Models\BlocoDeRelatorio;
use Filament\Relatorios\Models\Relatorio;
use Filament\Relatorios\Motor\AgregadosDoBloco;
use Filament\Relatorios\Motor\Automatica\FonteAutomatica;
use Filament\Relatorios\Motor\Automatica\FontesAutomaticas;
use Filament\Relatorios\Motor\DefinicaoDeDominio;
use Filament\Relatorios\Motor\FontePronta;
use Filament\Relatorios\Motor\RegistoDeDominios;
use Filament\Relatorios\Motor\ResolucaoDePeriodos;
use Filament\Relatorios\Pages\CentroDeRelatorios;
use Filament\Relatorios\Pages\Relatorios\Assistente\Concerns\ConstroiPassoBlocos;
use Filament\Relatorios\Pages\Relatorios\Assistente\Concerns\ConstroiPassoDatas;
use Filament\Relatorios\Pages\Relatorios\Assistente\Concerns\ConstroiPassoDetalhe;
use Filament\Relatorios\Pages\Relatorios\Assistente\Concerns\ConstroiPassoFiltros;
use Filament\Relatorios\Pages\Relatorios\Assistente\Concerns\ConstroiPassoGeral;
use Filament\Relatorios\Pages\Relatorios\Assistente\Concerns\ConstroiPassoPreVisualizacao;
use Filament\Relatorios\Pages\Relatorios\Assistente\Concerns\ConstroiPassoResumo;
use Filament\Relatorios\Pages\Relatorios\Assistente\Concerns\GravaRelatorio;
use Filament\Relatorios\Widgets\GraficoDoRelatorio;
use Filament\Relatorios\Widgets\IndicadorDoRelatorio;
use Filament\Relatorios\Widgets\TabelaDoRelatorio;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/**
 * O assistente de criar e editar relatorios: sete passos, informacao geral,
 * blocos, filtros, datas, detalhe, pre-visualizacao e resumo.
 *
 * Pagina sem HasTable: o construtor de blocos usa repetidores de formulario
 * normais e as pre-visualizacoes embutem os widgets por Livewire, nunca uma
 * tabela do Filament.
 *
 * Rota /admin/relatorios/assistente/{relatorio?}: cria sem parametro, edita
 * com o id. Sem entrada propria no menu, chega-se pelo centro.
 *
 * Os passos vivem um por ficheiro em Assistente/Concerns; os metodos que mais
 * de um passo usa ficam aqui.
 */
class AssistenteDeRelatorio extends Page implements HasForms
{
    use ConstroiPassoBlocos;
    use ConstroiPassoDatas;
    use ConstroiPassoDetalhe;
    use ConstroiPassoFiltros;
    use ConstroiPassoGeral;
    use ConstroiPassoPreVisualizacao;
    use ConstroiPassoResumo;
    use GravaRelatorio;
    use InteractsWithForms;

    protected static ?string $slug = 'relatorios/assistente/{relatorio?}';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** Nulavel com valor por omissao: o Shield instancia as Pages cruas. */
    public ?Relatorio $registo = null;

    public function mount(?string $relatorio = null): void
    {
        if ($relatorio !== null) {
            $this->registo = Relatorio::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $this->empresa())
                ->with('blocos')
                ->find($relatorio);

            if ($this->registo === null) {
                abort(404);
            }

            // Com a fonte desligada o assistente nao a mostra e gravar
            // estragava o bloco: volta ao centro, como o Abrir.
            if ($this->temFonteDesligada($this->registo)) {
                Notification::make()
                    ->title('A fonte deste relatório está desligada')
                    ->body('O ecrã de onde vêm os dados foi desligado nas Definições dos relatórios. O relatório volta a editar-se quando se ligar de novo.')
                    ->warning()
                    ->send();

                $this->redirect(CentroDeRelatorios::getUrl());

                return;
            }
        }

        $this->form->fill($this->registo === null ? $this->estadoVazio() : $this->estadoDoRegisto($this->registo));
    }

    public function getTitle(): string|Htmlable
    {
        return $this->registo === null ? 'Novo relatório' : 'Editar relatório';
    }

    /** @return array<string> */
    public function getBreadcrumbs(): array
    {
        return [
            CentroDeRelatorios::getUrl() => 'Centro de relatórios',
            $this->getTitle(),
        ];
    }

    public static function canAccess(): bool
    {
        $quem = auth()->user();

        if (! Acesso::eUtilizador($quem)) {
            return false;
        }

        return Acesso::gerir($quem);
    }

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
            ->components([
                Wizard::make([
                    $this->passoInformacaoGeral(),
                    $this->passoBlocos(),
                    $this->passoFiltros(),
                    $this->passoDatas(),
                    $this->passoDetalhe(),
                    $this->passoPreVisualizacao(),
                    $this->passoResumo(),
                ])->persistStepInQueryString(),
            ]);
    }

    /**
     * Gravar rascunho esta disponivel desde o primeiro passo; publicar valida
     * o formulario inteiro. Nenhum dos dois e o botao nativo do assistente.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->gravarRascunhoAction(),
            $this->publicarAction(),
        ];
    }

    protected function registoDeDominios(): RegistoDeDominios
    {
        return app(RegistoDeDominios::class);
    }

    private function temFonteDesligada(Relatorio $relatorio): bool
    {
        return $relatorio->blocos
            ->pluck('dominio')
            ->filter(fn (?string $chave): bool => filled($chave))
            ->contains(fn (string $chave): bool => $this->registoDeDominios()->desligada($chave));
    }

    protected function empresa(): string
    {
        return app(Empresa::class)->id();
    }

    /** @return array<string, string> */
    protected function opcoesDeDominio(?string $actual = null): array
    {
        return $this->registoDeDominios()->disponiveis()
            ->filter(fn (DefinicaoDeDominio $dominio): bool => ! ($dominio instanceof FontePronta) || $dominio->chave() === $actual)
            ->mapWithKeys(fn (DefinicaoDeDominio $d): array => [$d->chave() => $d->rotulo()])
            ->all();
    }

    /**
     * As mesmas fontes, para mostrar: as declaradas em «Fontes da casa» e as
     * dos ecras agrupadas como no menu, com as colunas que cada uma da. Sem
     * fontes automaticas, a lista simples de sempre.
     *
     * @return array<string, string|array<string, string>>
     */
    protected function opcoesDeDominioAgrupadas(?string $actual = null): array
    {
        $opcoes = $this->opcoesDeDominio($actual);
        $fontes = $this->registoDeDominios()->disponiveis()
            ->filter(fn (DefinicaoDeDominio $dominio): bool => array_key_exists($dominio->chave(), $opcoes));

        if (! $fontes->contains(fn (DefinicaoDeDominio $dominio): bool => $dominio instanceof FonteAutomatica)) {
            return $opcoes;
        }

        $grupos = [];

        foreach ($fontes as $dominio) {
            if (! $dominio instanceof FonteAutomatica) {
                $grupos['Fontes da casa'][$dominio->chave()] = $dominio->rotulo();
            }
        }

        $automaticas = $fontes->filter(fn (DefinicaoDeDominio $dominio): bool => $dominio instanceof FonteAutomatica);

        foreach (FontesAutomaticas::pelaOrdemDoMenu($automaticas) as $fonte) {
            $grupos[$fonte->grupoParaMostrar()][$fonte->chave()] = $fonte->rotuloComColunas();
        }

        return $grupos;
    }

    /**
     * So devolve dominios AUTORIZADOS: nunca se resolve, nem para
     * pre-visualizar, um dominio que esta conta nao pode ver, mesmo que a
     * chave ja esteja gravada num relatorio antigo.
     */
    protected function dominioDe(?string $chave): ?DefinicaoDeDominio
    {
        if (blank($chave)) {
            return null;
        }

        return $this->registoDeDominios()->disponiveis()
            ->first(fn (DefinicaoDeDominio $d): bool => $d->chave() === $chave);
    }

    /**
     * @param  array<int, array<string, mixed>>  $blocos
     * @return list<string>
     */
    protected function dominiosUsados(array $blocos): array
    {
        return collect($blocos)
            ->pluck('dominio')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * A forma da configuracao por tipo de bloco, usada tanto para gravar como
     * para montar a pre-visualizacao, para as duas nunca divergirem.
     *
     * @param  array<string, mixed>  $bloco
     * @return array<string, mixed>
     */
    protected function configuracaoFinalDoBloco(array $bloco): array
    {
        return match ($bloco['tipo'] ?? null) {
            TipoBlocoRelatorio::Grafico->value => [
                'feitio' => $bloco['feitio'] ?? 'coluna',
                'metrica_secundaria' => $bloco['metrica_secundaria'] ?? null,
                'conta_secundaria' => $bloco['conta_secundaria'] ?? null,
                'serie_por' => $bloco['serie_por'] ?? null,
                'consulta_grafico' => $bloco['consulta_grafico'] ?? null,
                'rotulo_da_medida' => $bloco['rotulo_da_medida'] ?? null,
                'rotulo_da_segunda_medida' => $bloco['rotulo_da_segunda_medida'] ?? null,
                'ordenar_grafico' => (bool) ($bloco['ordenar_grafico'] ?? false),
                'restringir' => $this->restringirDoBloco($bloco),
                'dimensao' => $bloco['dimensao'] ?? null,
                'metrica' => $bloco['metrica'] ?? null,
                'conta' => $bloco['conta'] ?? 'soma',
                'filtros_do_bloco' => $this->filtrosDoBlocoParaGravar($bloco),
            ],
            TipoBlocoRelatorio::Tabela->value => [
                'dimensao' => $this->primeiraDimensao($bloco),
                'dimensoes' => $this->dimensoesDoBloco($bloco),
                'colunas' => array_values((array) ($bloco['colunas'] ?? [])),
                'campos_de_linha' => array_values(array_intersect(
                    array_filter((array) ($bloco['campos_de_linha'] ?? []), 'is_string'),
                    array_keys($this->dominioDe($bloco['dominio'] ?? null)?->colunasDoDetalhe() ?? []),
                )),
                'calculos_por_linha' => $this->calculosPorLinhaValidos($bloco['dominio'] ?? null, (array) ($bloco['calculos_por_linha'] ?? [])),
                'agregados' => array_map(
                    fn (array $agregado): array => [
                        'coluna' => $agregado['escolha']->metrica,
                        'funcao' => $agregado['escolha']->agregacao,
                    ],
                    AgregadosDoBloco::de($this->dominioDe($bloco['dominio'] ?? null), (array) ($bloco['agregados'] ?? [])),
                ),
                'colunas_de_nomes' => array_values(array_filter(
                    (array) ($bloco['colunas_de_nomes'] ?? []),
                    fn (mixed $chave): bool => is_string($chave) && $chave !== '',
                )),
                'ranking' => (bool) ($bloco['ranking'] ?? false),
                'ordenar_por' => $bloco['ordenar_por'] ?? null,
                'ordens' => collect($bloco['ordens'] ?? [])
                    ->filter(fn (mixed $ordem): bool => is_array($ordem) && is_string($ordem['coluna'] ?? null) && filled($ordem['coluna']))
                    ->map(fn (array $ordem): array => [
                        'coluna' => $ordem['coluna'],
                        'sentido' => ($ordem['sentido'] ?? null) === 'desc' ? 'desc' : 'asc',
                    ])
                    ->unique('coluna')
                    ->take(10)
                    ->values()
                    ->all(),
                'sentido' => ($bloco['sentido'] ?? 'desc') === 'asc' ? 'asc' : 'desc',
                'lugar_dentro_de' => $bloco['lugar_dentro_de'] ?? null,
                'rotulos_das_colunas' => collect($bloco['rotulos_das_colunas'] ?? [])
                    ->filter(fn (mixed $rotulo, mixed $coluna): bool => is_string($coluna) && is_string($rotulo) && trim($rotulo) !== '')
                    ->map(fn (string $rotulo): string => mb_substr(trim($rotulo), 0, 120))
                    ->all(),
                'ordem_das_colunas' => array_values(array_filter((array) ($bloco['ordem_das_colunas'] ?? []), 'is_string')),
                'restringir' => $this->restringirDoBloco($bloco),
                'so_as_minhas' => (bool) ($bloco['so_as_minhas'] ?? false),
                'filtros_do_bloco' => $this->filtrosDoBlocoParaGravar($bloco),
                'colunas_calculadas' => collect((array) ($bloco['colunas_calculadas'] ?? []))
                    ->filter(fn (mixed $c): bool => is_array($c) && filled($c['chave'] ?? null) && filled($c['formula'] ?? null))
                    ->map(fn (array $c): array => [
                        'chave' => (string) $c['chave'],
                        'rotulo' => (string) ($c['rotulo'] ?? $c['chave']),
                        'formula' => (string) $c['formula'],
                    ])
                    ->values()
                    ->all(),
            ],
            TipoBlocoRelatorio::Numero->value => [
                'metrica' => $bloco['metrica'] ?? null,
                'conta' => $bloco['conta'] ?? 'soma',
                'filtros_do_bloco' => $this->filtrosDoBlocoParaGravar($bloco),
            ],
            TipoBlocoRelatorio::Texto->value => [
                'corpo' => $bloco['corpo'] ?? null,
            ],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $bloco
     */
    protected function primeiraDimensao(array $bloco): ?string
    {
        $dimensoes = $this->dimensoesDoBloco($bloco);

        if ($dimensoes !== []) {
            return $dimensoes[0];
        }

        $unica = $bloco['dimensao'] ?? null;

        return is_string($unica) && $unica !== '' ? $unica : null;
    }

    /**
     * @param  array<string, mixed>  $bloco
     * @return list<string>
     */
    protected function dimensoesDoBloco(array $bloco): array
    {
        $dimensoes = array_values(array_filter(
            (array) ($bloco['dimensoes'] ?? []),
            fn (mixed $chave): bool => is_string($chave) && $chave !== '',
        ));

        if ($dimensoes === [] && is_string($bloco['dimensao'] ?? null) && $bloco['dimensao'] !== '') {
            return [$bloco['dimensao']];
        }

        return $dimensoes;
    }

    /**
     * @param  array<string, mixed>  $bloco
     * @return array<string, string>
     */
    protected function restringirDoBloco(array $bloco): array
    {
        $professor = ($bloco['so_as_minhas'] ?? false)
            ? auth()->user()?->professor?->getKey()
            : ($bloco['restringir_professor'] ?? null);

        return array_filter([
            'ano' => isset($bloco['restringir_ano']) ? (string) $bloco['restringir_ano'] : null,
            'classe_id' => isset($bloco['restringir_classe']) ? (string) $bloco['restringir_classe'] : null,
            'periodo_id' => isset($bloco['restringir_periodo']) ? (string) $bloco['restringir_periodo'] : null,
            'disciplina_id' => isset($bloco['restringir_disciplina']) ? (string) $bloco['restringir_disciplina'] : null,
            'turma_id' => isset($bloco['restringir_turma']) ? (string) $bloco['restringir_turma'] : null,
            'professor_id' => $professor === null ? null : (string) $professor,
        ], fn (?string $valor): bool => filled($valor));
    }

    /**
     * @param  array<string, mixed>  $bloco
     * @return list<array<string, mixed>>
     */
    protected function filtrosDoBlocoParaGravar(array $bloco): array
    {
        return array_values(array_filter(
            (array) ($bloco['filtros_do_bloco'] ?? []),
            'is_array',
        ));
    }

    /** @return class-string */
    protected function widgetDoTipo(?string $tipo): string
    {
        return match ($tipo) {
            TipoBlocoRelatorio::Tabela->value => TabelaDoRelatorio::class,
            TipoBlocoRelatorio::Numero->value => IndicadorDoRelatorio::class,
            default => GraficoDoRelatorio::class,
        };
    }

    /**
     * @param  array<string, mixed>  $bloco
     * @param  array<string, mixed>  $raiz
     * @return array<string, mixed>
     */
    protected function configuracaoDoBloco(array $bloco, array $raiz, bool $misturados, int $limite = 50): array
    {
        $dominio = $bloco['dominio'] ?? null;

        return [
            'dominio' => $dominio,
            'tipo' => $bloco['tipo'] ?? null,
            'titulo' => $bloco['titulo'] ?? null,
            'config' => $this->configuracaoFinalDoBloco($bloco),
            'filtros' => ($misturados && $dominio !== null)
                ? (array) ($raiz['filtros_por_dominio'][$dominio] ?? [])
                : [],
            'filtros_relatorio' => $misturados ? [] : (array) ($raiz['filtros_relatorio'] ?? []),
            'datas' => (array) ($raiz['datas'] ?? []),
            'limite' => $limite,
        ];
    }

    /** @return array<string, mixed> */
    protected function estadoVazio(): array
    {
        return [
            'tipo' => TipoRelatorio::Painel->value,
            'disponibilidade' => DisponibilidadeRelatorio::Privado->value,
            'papeis_visiveis' => [],
            'blocos' => [],
            'filtros_relatorio' => [],
            'filtros_por_dominio' => [],
            'datas' => ['periodo' => ResolucaoDePeriodos::omissao()],
            'detalhe_por_dominio' => [],
        ];
    }

    /**
     * Refaz o estado do assistente a partir de um relatorio gravado: o inverso
     * da gravacao. Os filtros e o detalhe por dominio vem do PRIMEIRO bloco de
     * cada dominio, que todos os blocos do mesmo dominio guardam a mesma copia.
     *
     * @return array<string, mixed>
     */
    protected function estadoDoRegisto(Relatorio $relatorio): array
    {
        $blocos = $relatorio->blocos->map(fn (BlocoDeRelatorio $bloco): array => [
            'tipo' => $bloco->tipo->value,
            'titulo' => $bloco->titulo,
            'dominio' => $bloco->dominio ?: null,
            'dimensao' => $bloco->config['dimensao'] ?? null,
            'dimensoes' => $bloco->config['dimensoes'] ?? [],
            'metrica' => $bloco->config['metrica'] ?? null,
            'conta' => $bloco->config['conta'] ?? 'soma',
            'feitio' => $bloco->config['feitio'] ?? 'coluna',
            'metrica_secundaria' => $bloco->config['metrica_secundaria'] ?? null,
            'conta_secundaria' => $bloco->config['conta_secundaria'] ?? null,
            'serie_por' => $bloco->config['serie_por'] ?? null,
            'consulta_grafico' => $bloco->config['consulta_grafico'] ?? null,
            'rotulo_da_medida' => $bloco->config['rotulo_da_medida'] ?? null,
            'rotulo_da_segunda_medida' => $bloco->config['rotulo_da_segunda_medida'] ?? null,
            'ordenar_grafico' => $bloco->config['ordenar_grafico'] ?? false,
            'colunas' => $bloco->config['colunas'] ?? [],
            'campos_de_linha' => $bloco->config['campos_de_linha'] ?? [],
            'agregados' => $bloco->config['agregados'] ?? [],
            'calculos_por_linha' => $bloco->config['calculos_por_linha'] ?? [],
            'colunas_de_nomes' => $bloco->config['colunas_de_nomes'] ?? [],
            'colunas_calculadas' => $bloco->config['colunas_calculadas'] ?? [],
            'ordenar_por' => $bloco->config['ordenar_por'] ?? null,
            'ordens' => $bloco->config['ordens'] ?? (
                empty($bloco->config['ranking']) && filled($bloco->config['ordenar_por'] ?? null)
                    ? [['coluna' => $bloco->config['ordenar_por'], 'sentido' => $bloco->config['sentido'] ?? 'desc']]
                    : []
            ),
            'sentido' => $bloco->config['sentido'] ?? 'desc',
            'ranking' => $bloco->config['ranking'] ?? false,
            'lugar_dentro_de' => $this->eFonte($bloco->dominio)
                ? (array) ($bloco->config['lugar_dentro_de'] ?? [])
                : ($bloco->config['lugar_dentro_de'] ?? null),
            'ordem_das_colunas' => $bloco->config['ordem_das_colunas'] ?? [],
            'rotulos_das_colunas' => $bloco->config['rotulos_das_colunas'] ?? [],
            'restringir_ano' => $bloco->config['restringir']['ano'] ?? null,
            'restringir_classe' => $bloco->config['restringir']['classe_id'] ?? null,
            'restringir_turma' => $bloco->config['restringir']['turma_id'] ?? null,
            'restringir_disciplina' => $bloco->config['restringir']['disciplina_id'] ?? null,
            'restringir_periodo' => $bloco->config['restringir']['periodo_id'] ?? null,
            'restringir_professor' => $bloco->config['restringir']['professor_id'] ?? null,
            'so_as_minhas' => $bloco->config['so_as_minhas'] ?? false,
            'filtros_do_bloco' => $bloco->config['filtros_do_bloco'] ?? [],
            'corpo' => $bloco->config['corpo'] ?? null,
        ])->all();

        $filtrosPorDominio = [];
        $detalhePorDominio = [];

        foreach ($relatorio->blocos as $bloco) {
            if ($bloco->dominio === null || $bloco->dominio === '') {
                continue;
            }

            $filtrosPorDominio[$bloco->dominio] ??= $bloco->filtros ?? [];
            $detalhePorDominio[$bloco->dominio] ??= $bloco->colunas_do_detalhe ?? [];
        }

        return [
            'nome' => $relatorio->nome,
            'descricao' => $relatorio->descricao,
            'tipo' => $relatorio->tipo->value,
            'disponibilidade' => $relatorio->disponibilidade->value,
            'papeis_visiveis' => $relatorio->papeisVisiveisIds(),
            'blocos' => $blocos,
            'filtros_relatorio' => $this->filtrosVisiveis($relatorio),
            'filtros_por_dominio' => $filtrosPorDominio,
            'datas' => [
                'periodo' => $relatorio->datas['periodo'] ?? ResolucaoDePeriodos::omissao(),
                'de' => $relatorio->datas['de'] ?? null,
                'ate' => $relatorio->datas['ate'] ?? null,
                'colunas' => $relatorio->datas['colunas'] ?? [],
            ],
            'detalhe_por_dominio' => $detalhePorDominio,
        ];
    }

    /**
     * O ano gravado no corte antigo (os três campos fixos) aparece como regra
     * no passo Filtros, para a pessoa a ver e a mudar sem aqueles campos.
     *
     * @return list<array<string, mixed>>
     */
    protected function filtrosVisiveis(Relatorio $relatorio): array
    {
        $filtros = $relatorio->filtros ?? [];

        if ($filtros !== []) {
            return $filtros;
        }

        $regras = [];

        foreach ($relatorio->blocos as $bloco) {
            $ano = $bloco->config['restringir']['ano'] ?? null;

            if (! filled($ano)) {
                continue;
            }

            $regras[] = [
                'type' => 'ano',
                'data' => [
                    'operator' => 'equals',
                    'settings' => ['text' => (string) $ano],
                ],
            ];
        }

        return $regras;
    }
}
