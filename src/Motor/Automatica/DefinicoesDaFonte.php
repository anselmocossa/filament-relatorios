<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\Automatica;

use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Ligadores\Omissao\EmpresaUnica;
use Filament\Relatorios\Models\DefinicaoDeRelatorios;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Schema;

/**
 * O tecto do programador (config) mais as escolhas da empresa (a linha em
 * definicoes_de_relatorios). A empresa so escolhe dentro do tecto: nunca liga
 * o que o config desligou nem mostra uma coluna que o config esconde.
 *
 * Sem a tabela (um projecto que ainda nao correu a migracao) vale so o
 * config.
 */
final class DefinicoesDaFonte
{
    /** @var array<string, DefinicaoDeRelatorios|null> */
    private array $linhas = [];

    private ?bool $haTabela = null;

    /** O interruptor do programador, para todas as empresas. */
    public function ligadaPeloProgramador(): bool
    {
        return (bool) config('relatorios.fonte_automatica.ligada', true);
    }

    public function ligada(): bool
    {
        return $this->ligadaPeloProgramador() && ($this->linha()?->fonte_automatica ?? true);
    }

    public function fonteLigada(string $chave): bool
    {
        return ! in_array($chave, $this->linha()?->fontes_desligadas ?? [], true);
    }

    /** @return list<string> as colunas do ecra que esta empresa escondeu nesta fonte */
    public function colunasEscondidas(string $chave): array
    {
        return array_values((array) (($this->linha()?->colunas_escondidas ?? [])[$chave] ?? []));
    }

    /**
     * Muda quando as escolhas da empresa mudam (pelo conteudo, nao pela hora:
     * duas gravacoes no mesmo segundo tem de dar versoes diferentes): entra na
     * chave da cache das fontes.
     */
    public function versao(): string
    {
        $linha = $this->linha();

        if ($linha === null) {
            return '';
        }

        return md5(serialize([$linha->fonte_automatica, $linha->fontes_desligadas, $linha->colunas_escondidas]));
    }

    public function linha(): ?DefinicaoDeRelatorios
    {
        if (! $this->temTabela()) {
            return null;
        }

        $empresa = $this->empresa();

        if (! array_key_exists($empresa, $this->linhas)) {
            $this->linhas[$empresa] = DefinicaoDeRelatorios::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $empresa)
                ->first();
        }

        return $this->linhas[$empresa];
    }

    /**
     * Grava as escolhas da empresa actual. Uma fonte ou uma coluna fora do
     * tecto nunca chega aqui: quem chama passa so as que o tecto deixa.
     *
     * @param  list<string>  $fontesDesligadas
     * @param  array<string, list<string>>  $colunasEscondidas
     */
    public function gravar(bool $ligada, array $fontesDesligadas, array $colunasEscondidas, ?Authenticatable $quem = null): DefinicaoDeRelatorios
    {
        $empresa = $this->empresa();

        $linha = DefinicaoDeRelatorios::query()->withoutGlobalScope('tenant')->firstOrNew(['tenant_id' => $empresa]);
        $linha->fill([
            'fonte_automatica' => $ligada,
            'fontes_desligadas' => array_values(array_unique($fontesDesligadas)),
            'colunas_escondidas' => array_filter(array_map(
                fn (array $colunas): array => array_values(array_unique($colunas)),
                $colunasEscondidas,
            )),
            'actualizado_por' => $quem?->getAuthIdentifier(),
        ]);
        $linha->save();

        $this->linhas[$empresa] = $linha;

        return $linha;
    }

    public function esquecer(): void
    {
        $this->linhas = [];
        $this->haTabela = null;
    }

    private function empresa(): string
    {
        return app(Empresa::class)->actual() ?? EmpresaUnica::ID;
    }

    private function temTabela(): bool
    {
        return $this->haTabela ??= Schema::hasTable('definicoes_de_relatorios');
    }
}
