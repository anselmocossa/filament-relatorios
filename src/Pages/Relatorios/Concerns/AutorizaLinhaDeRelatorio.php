<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Concerns;

use Filament\Relatorios\Acesso;
use Filament\Relatorios\Enums\DisponibilidadeRelatorio;
use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Models\Relatorio;
use Filament\Relatorios\Motor\RegistoDeDominios;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Permissao LINHA A LINHA: um relatorio so se ve quando TODOS os dominios
 * usados pelos seus blocos passam o portao do registo (falha fechada, um
 * relatorio misto exige os dois, nunca um so) E (e de quem o fez OU esta
 * publicado e a disponibilidade deixa).
 *
 * A matriz: privado, so o dono; da escola, toda a gente que tenha acesso aos
 * dominios (esse portao mantem-se SEMPRE); papeis, o dono e quem gere sempre,
 * e os restantes so com UM dos papeis marcados, sendo que uma lista vazia vale
 * o mesmo que "da escola".
 *
 * Partilhado pela lista do centro, que filtra ao nivel da CONSULTA para nunca
 * trazer ao Livewire uma linha que depois teria de esconder em PHP, e pela
 * pagina do relatorio, que repete a MESMA verificacao no mount(): nunca se
 * confia que a lista ja filtrou, senao entra-se por URL.
 */
trait AutorizaLinhaDeRelatorio
{
    protected function registo(): RegistoDeDominios
    {
        return app(RegistoDeDominios::class);
    }

    protected function empresa(): string
    {
        return app(Empresa::class)->id();
    }

    /**
     * As chaves de dominio dos blocos. Um bloco de texto nao tem dominio e
     * nao conta para o portao.
     *
     * @return list<string>
     */
    protected function dominiosDoRelatorio(Relatorio $relatorio): array
    {
        return $relatorio->blocos
            ->pluck('dominio')
            ->filter(fn (?string $chave): bool => filled($chave))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * As fontes automaticas do relatorio que estao desligadas: o relatorio
     * fica na lista, com o aviso, e nao executa.
     *
     * @return list<string>
     */
    protected function fontesDesligadasDe(Relatorio $relatorio): array
    {
        return array_values(array_filter(
            $this->dominiosDoRelatorio($relatorio),
            fn (string $chave): bool => $this->registo()->desligada($chave),
        ));
    }

    protected function podeVerRelatorio(Relatorio $relatorio, ?Authenticatable $quem): bool
    {
        if (! Acesso::eUtilizador($quem)) {
            return false;
        }

        if (Acesso::podeTudo($quem)) {
            return true;
        }

        if ($relatorio->ePrivado() && (string) $relatorio->criado_por !== (string) $quem->getAuthIdentifier()) {
            return false;
        }

        // Partilhado mas ainda em rascunho: so quem o pode editar.
        if ($relatorio->ePartilhado() && $relatorio->eRascunho()
            && (string) $relatorio->criado_por !== (string) $quem->getAuthIdentifier()
            && ! $this->podeGerirRelatorios($quem)) {
            return false;
        }

        foreach ($this->dominiosDoRelatorio($relatorio) as $chave) {
            $dominio = $this->registo()->encontrar($chave);

            if ($dominio === null || ! $this->registo()->pode($quem, $dominio)) {
                return false;
            }
        }

        if (
            $relatorio->temRestricaoDePapeis()
            && (string) $relatorio->criado_por !== (string) $quem->getAuthIdentifier()
            && ! $this->podeGerirRelatorios($quem)
            && ! $this->temPapelVisivel($relatorio, $quem)
        ) {
            return false;
        }

        return true;
    }

    /**
     * O mesmo portao dos papeis, ao nivel da CONSULTA. A disponibilidade "da
     * escola" nunca e filtrada aqui: a restricao por papel e exclusiva da
     * terceira opcao.
     */
    protected function filtrarPorPapeis(Builder $consulta, ?Authenticatable $quem): Builder
    {
        if (! Acesso::eUtilizador($quem)) {
            return $consulta->whereRaw('1 = 0');
        }

        if (Acesso::podeTudo($quem) || $this->podeGerirRelatorios($quem)) {
            return $consulta;
        }

        $papeis = $this->papeisDaConta($quem);

        return $consulta->where(function (Builder $condicao) use ($quem, $papeis): void {
            $condicao->where('criado_por', $quem->getAuthIdentifier())
                ->orWhere('disponibilidade', '!=', DisponibilidadeRelatorio::Papeis->value)
                ->orWhereNull('papeis_visiveis')
                ->orWhereJsonLength('papeis_visiveis', 0);

            foreach ($papeis as $papel) {
                $condicao->orWhereJsonContains('papeis_visiveis', $papel);
            }
        });
    }

    protected function temPapelVisivel(Relatorio $relatorio, Authenticatable $quem): bool
    {
        return array_intersect($relatorio->papeisVisiveisIds(), $this->papeisDaConta($quem)) !== [];
    }

    /** @return list<int> */
    protected function papeisDaConta(Authenticatable $quem): array
    {
        return Acesso::papeisDe($quem);
    }

    /**
     * O mesmo filtro, ao nivel da CONSULTA: fica de fora o relatorio que tenha
     * pelo menos um bloco cujo dominio nao esteja entre os autorizados.
     */
    protected function filtrarPorDominios(Builder $consulta): Builder
    {
        // As fontes que a conta pode usar, mais as automaticas desligadas
        // cujo ecra ela abre: esses relatorios ficam, com o aviso.
        $autorizados = $this->registo()->chavesNaLista();

        return $consulta->whereDoesntHave('blocos', function (Builder $blocos) use ($autorizados): void {
            $blocos->whereNotNull('dominio')
                ->where('dominio', '!=', '')
                ->when(
                    $autorizados !== [],
                    fn (Builder $q): Builder => $q->whereNotIn('dominio', $autorizados),
                );
        });
    }

    /** Editar, duplicar e apagar: so quem o fez ou quem gere relatorios. */
    protected function podeEditarRelatorio(Relatorio $relatorio, ?Authenticatable $quem): bool
    {
        if (! Acesso::eUtilizador($quem)) {
            return false;
        }

        return (string) $relatorio->criado_por === (string) $quem->getAuthIdentifier()
            || $this->podeGerirRelatorios($quem);
    }

    protected function podeGerirRelatorios(?Authenticatable $quem = null): bool
    {
        $quem ??= auth()->user();

        if (! Acesso::eUtilizador($quem)) {
            return false;
        }

        if (Acesso::podeTudo($quem)) {
            return true;
        }

        return Acesso::gerir($quem);
    }
}
