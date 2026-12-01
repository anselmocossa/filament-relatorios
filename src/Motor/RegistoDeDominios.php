<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Filament\Relatorios\Acesso;
use Filament\Relatorios\Ligadores\Modulos;
use Filament\Relatorios\Motor\Automatica\FonteAutomatica;
use Filament\Relatorios\Motor\Automatica\FontesAutomaticas;
use Filament\Relatorios\Motor\Excepcoes\FonteDesligada;
use Filament\Relatorios\Motor\Excepcoes\SemAcessoAoDominio;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;

/**
 * O registo dos dominios do centro de relatorios e o portao de entrada:
 * modulo ligado na escola mais permissao de quem esta a ver. Falha fechada.
 *
 * Le config('relatorios.dominios'), uma lista de classes, junta-lhe as
 * fontes automaticas (os ecras do painel) e guarda o que resolveu por
 * instancia. As declaradas vem primeiro.
 */
final class RegistoDeDominios
{
    /** @var Collection<int, DefinicaoDeDominio>|null */
    private ?Collection $cache = null;

    /**
     * Todos os dominios registados, sem portao nenhum.
     *
     * @return Collection<int, DefinicaoDeDominio>
     */
    public function todos(): Collection
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        /** @var list<class-string<DefinicaoDeDominio>> $classes */
        $classes = Config::array('relatorios.dominios', []);

        return $this->cache = collect($classes)
            ->map(fn (string $classe): DefinicaoDeDominio => app($classe))
            ->concat(app(FontesAutomaticas::class)->todas())
            ->values();
    }

    public function encontrar(string $chave): ?DefinicaoDeDominio
    {
        return $this->todos()->first(fn (DefinicaoDeDominio $dominio): bool => $dominio->chave() === $chave);
    }

    /**
     * Os dominios que esta escola e esta conta podem ver: e o que alimenta o
     * assistente e o filtro linha a linha do centro.
     *
     * @return Collection<int, DefinicaoDeDominio>
     */
    public function disponiveis(?Authenticatable $quem = null): Collection
    {
        $quem ??= auth()->user();

        return $this->todos()->filter(fn (DefinicaoDeDominio $dominio): bool => $this->pode($quem, $dominio));
    }

    public function pode(?Authenticatable $quem, DefinicaoDeDominio $dominio): bool
    {
        if (! app(Modulos::class)->activo($dominio->modulo())) {
            return false;
        }

        if ($quem === null) {
            return false;
        }

        if ($dominio instanceof DecideOAcesso) {
            return $dominio->podeVer($quem);
        }

        return Acesso::pode($quem, $dominio->permissao());
    }

    /**
     * Resolve e autoriza de uma vez: usar sempre antes de executar ou
     * exportar, mesmo que a lista ja tenha filtrado.
     *
     * @throws SemAcessoAoDominio
     */
    public function exigir(string $chave, ?Authenticatable $quem = null): DefinicaoDeDominio
    {
        $dominio = $this->encontrar($chave);

        if ($dominio === null && $this->desligada($chave)) {
            throw FonteDesligada::daChave($chave);
        }

        if ($dominio === null) {
            throw new SemAcessoAoDominio("Domínio de relatório desconhecido: {$chave}.");
        }

        if (! $this->pode($quem ?? auth()->user(), $dominio)) {
            throw new SemAcessoAoDominio("Sem acesso ao domínio {$chave}.");
        }

        return $dominio;
    }

    /**
     * Uma fonte automatica cujo ecra existe no painel mas que nao esta entre
     * as fontes: desligada pelo programador, pela empresa ou fora do tecto.
     */
    public function desligada(string $chave): bool
    {
        return str_starts_with($chave, FonteAutomatica::PREFIXO)
            && $this->encontrar($chave) === null
            && app(FontesAutomaticas::class)->recursoDaChave($chave) !== null;
    }

    /**
     * As fontes que a lista do centro mostra a esta conta: as que pode usar e
     * as automaticas desligadas cujo ecra ela abre (o relatorio aparece com o
     * aviso e sem Abrir). Quem nao abre o ecra nunca ve o relatorio.
     *
     * @return list<string>
     */
    public function chavesNaLista(?Authenticatable $quem = null): array
    {
        $quem ??= auth()->user();
        $chaves = $this->disponiveis($quem)->map(fn (DefinicaoDeDominio $dominio): string => $dominio->chave())->values()->all();

        foreach (app(FontesAutomaticas::class)->recursos() as $recurso) {
            $chave = FonteAutomatica::chaveDe($recurso);

            if ($this->encontrar($chave) !== null) {
                continue;
            }

            if ((new FonteAutomatica($recurso, []))->podeVer($quem)) {
                $chaves[] = $chave;
            }
        }

        return $chaves;
    }

    /** Esquece o que resolveu: para os testes, que trocam de configuracao no mesmo processo. */
    public function esquecer(): void
    {
        $this->cache = null;
        app(FontesAutomaticas::class)->esquecer();
    }
}
