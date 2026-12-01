<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Automatica;

use Filament\Facades\Filament;
use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Ligadores\Omissao\EmpresaUnica;
use Filament\Relatorios\Motor\DefinicaoDeDominio;
use Filament\Relatorios\Motor\TemModelo;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use ReflectionClass;
use Throwable;

/**
 * Os ecras dos paineis com o plugin, como fontes de dados. Passam pelo tecto
 * do programador (config relatorios.fonte_automatica) e pelas escolhas da
 * empresa (DefinicoesDaFonte), e saem os ecras cujo modelo ja tem uma fonte
 * declarada: a declarada ganha.
 *
 * Guarda o que montou por empresa e por configuracao, ate ao fim do pedido.
 */
final class FontesAutomaticas
{
    /** @var array<string, Collection<int, FonteAutomatica>> */
    private array $cache = [];

    /** @var list<class-string<resource>>|null */
    private ?array $recursos = null;

    /** A chave da fonte nos blocos (blocos_relatorio.dominio) tem 80 caracteres. */
    private const TAMANHO_DA_CHAVE = 80;

    public function __construct(
        private readonly LeitorDoRecurso $leitor,
        private readonly ClassificadorDeColunas $classificador,
        private readonly DefinicoesDaFonte $definicoes,
    ) {}

    /**
     * As fontes que esta empresa ve no assistente: o tecto mais as escolhas
     * dela.
     *
     * @return Collection<int, FonteAutomatica>
     */
    public function todas(): Collection
    {
        if (! $this->definicoes->ligada()) {
            return collect();
        }

        return $this->cache['empresa|'.$this->chaveDaCache()] ??= $this->montar(daEmpresa: true);
    }

    /**
     * Todas as que o tecto deixa, sem as escolhas da empresa: a lista do ecra
     * das definicoes, onde a empresa as liga e desliga.
     *
     * @return Collection<int, FonteAutomatica>
     */
    public function candidatas(): Collection
    {
        if (! $this->definicoes->ligadaPeloProgramador()) {
            return collect();
        }

        return $this->cache['tecto|'.$this->chaveDaCache()] ??= $this->montar(daEmpresa: false);
    }

    public function encontrar(string $chave): ?FonteAutomatica
    {
        if (! str_starts_with($chave, FonteAutomatica::PREFIXO)) {
            return null;
        }

        return $this->todas()->first(fn (FonteAutomatica $fonte): bool => $fonte->chave() === $chave);
    }

    public function esquecer(): void
    {
        $this->cache = [];
        $this->recursos = null;
        $this->definicoes->esquecer();
    }

    /**
     * O ecra de uma chave auto:slug entre os ecras dos paineis, sem tecto nem
     * escolhas: diz se uma fonte que nao aparece existe e esta desligada.
     *
     * @return class-string<resource>|null
     */
    public function recursoDaChave(string $chave): ?string
    {
        if (! str_starts_with($chave, FonteAutomatica::PREFIXO)) {
            return null;
        }

        foreach ($this->recursos() as $recurso) {
            if (FonteAutomatica::chaveDe($recurso) === $chave) {
                return $recurso;
            }
        }

        return null;
    }

    /**
     * Os ecras dos paineis que tem o plugin e que tem lista, antes do tecto.
     *
     * @return list<class-string<resource>>
     */
    public function recursos(): array
    {
        if ($this->recursos !== null) {
            return $this->recursos;
        }

        $recursos = [];

        foreach (Filament::getPanels() as $painel) {
            if (! $painel->hasPlugin('relatorios')) {
                continue;
            }

            foreach ($painel->getResources() as $recurso) {
                // Os ecras do proprio plugin (os relatorios) nunca sao fonte.
                if (str_starts_with($recurso::getModel(), 'Filament\\Relatorios\\Models\\')) {
                    continue;
                }

                // Os ecras de pacotes instalados (Shield, Launchpad...) nao sao
                // ecras do projecto: so entram se o programador os incluir.
                if (self::vemDeUmPacote($recurso) && ! in_array($recurso, (array) config('relatorios.fonte_automatica.modelos.incluir', []), true)) {
                    continue;
                }

                if ($this->leitor->paginaDeLista($recurso) !== null) {
                    $recursos[$recurso] = true;
                }
            }
        }

        return $this->recursos = array_keys($recursos);
    }

    /** Uma classe que vive na pasta vendor: vem de um pacote, nao do projecto. */
    public static function vemDeUmPacote(string $classe): bool
    {
        $ficheiro = (string) (new ReflectionClass($classe))->getFileName();

        return str_contains(str_replace('\\', '/', $ficheiro), '/vendor/');
    }

    /**
     * As fontes pela ordem do menu: os grupos como aparecem no painel, os
     * ecras sem grupo no fim, e dentro de cada grupo a ordem de navegacao.
     *
     * @param  iterable<FonteAutomatica>  $fontes
     * @return list<FonteAutomatica>
     */
    public static function pelaOrdemDoMenu(iterable $fontes): array
    {
        $ordemDosGrupos = [];
        $linhas = [];

        foreach ($fontes as $fonte) {
            $grupo = $fonte->grupo();
            $posicao = $grupo === null ? PHP_INT_MAX : ($ordemDosGrupos[$grupo] ??= count($ordemDosGrupos));
            $linhas[] = [[$posicao, $fonte->recurso()::getNavigationSort() ?? PHP_INT_MAX, $fonte->rotulo()], $fonte];
        }

        usort($linhas, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_map(fn (array $linha): FonteAutomatica => $linha[1], $linhas);
    }

    /**
     * O tecto do programador: incluir (vazio e todos) e excluir, por modelo
     * ou por recurso.
     *
     * @param  class-string<resource>  $recurso
     */
    public function dentroDoTecto(string $recurso): bool
    {
        $modelo = $recurso::getModel();
        $nomeia = fn (array $lista): bool => in_array($modelo, $lista, true) || in_array($recurso, $lista, true);
        $incluir = (array) config('relatorios.fonte_automatica.modelos.incluir', []);

        if ($incluir !== [] && ! $nomeia($incluir)) {
            return false;
        }

        return ! $nomeia((array) config('relatorios.fonte_automatica.modelos.excluir', []));
    }

    /**
     * As colunas que o programador nunca deixa sair: as de todos os modelos
     * ('*') mais as do modelo.
     *
     * @param  class-string<Model>  $modelo
     * @return list<string>
     */
    public function colunasEscondidas(string $modelo): array
    {
        $config = (array) config('relatorios.fonte_automatica.colunas_escondidas', []);

        return array_values(array_unique([...(array) ($config['*'] ?? []), ...(array) ($config[$modelo] ?? [])]));
    }

    /** @return Collection<int, FonteAutomatica> */
    private function montar(bool $daEmpresa): Collection
    {
        $declarados = $this->modelosDeclarados();
        $fontes = collect();

        foreach ($this->recursos() as $recurso) {
            $modelo = $recurso::getModel();
            $chave = FonteAutomatica::chaveDe($recurso);

            if (in_array($modelo, $declarados, true) || ! $this->dentroDoTecto($recurso) || mb_strlen($chave) > self::TAMANHO_DA_CHAVE) {
                continue;
            }

            if ($daEmpresa && ! $this->definicoes->fonteLigada($chave)) {
                continue;
            }

            $escondidas = $this->colunasEscondidas($modelo);

            if ($daEmpresa) {
                $escondidas = [...$escondidas, ...$this->definicoes->colunasEscondidas($chave)];
            }

            $colunas = $this->leitor->colunas($recurso, $escondidas);

            if ($colunas === null || $colunas === []) {
                continue;
            }

            $fontes->push(new FonteAutomatica($recurso, $colunas, $this->classificador->isolada(app($modelo))));
        }

        return $fontes->values();
    }

    /**
     * Os modelos das fontes declaradas: pelo TemModelo ou, sem ele, pelo
     * modelo da consulta base (montada, nunca corrida).
     *
     * @return list<class-string<Model>>
     */
    private function modelosDeclarados(): array
    {
        $empresa = app(Empresa::class)->actual() ?? EmpresaUnica::ID;
        $modelos = [];

        foreach ((array) config('relatorios.dominios', []) as $classe) {
            try {
                /** @var DefinicaoDeDominio $dominio */
                $dominio = app($classe);
                $modelos[] = $dominio instanceof TemModelo
                    ? $dominio->modelo()
                    : $dominio->consultaBase($empresa)->getModel()::class;
            } catch (Throwable) {
                continue;
            }
        }

        return $modelos;
    }

    private function chaveDaCache(): string
    {
        try {
            $empresa = app(Empresa::class)->actual() ?? '';
        } catch (Throwable) {
            $empresa = '';
        }

        return $empresa.'|'.$this->definicoes->versao().'|'.md5(serialize([config('relatorios.fonte_automatica'), config('relatorios.dominios')]));
    }
}
