<?php

declare(strict_types=1);

namespace Filament\Relatorios\Ligadores;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A empresa (escola, loja, instituicao) a que pertencem os relatorios.
 *
 * O plugin guarda sempre a coluna da empresa (tenant_id). Um projecto sem
 * empresas fica com uma so, EmpresaUnica, e nao escreve nada.
 */
interface Empresa
{
    /** O id da empresa do pedido, ou null quando ainda nao ha nenhuma resolvida. */
    public function actual(): ?string;

    /** O id da empresa do pedido. Falha fechada: lanca se devia haver e nao ha. */
    public function id(): string;

    /** O nome que sai no cabecalho dos documentos. */
    public function nome(?string $id = null): string;

    /**
     * Poe a empresa no contexto (trabalhos de fundo e comandos, que nao
     * passam pelo pedido). Devolve falso quando a empresa ja nao existe.
     */
    public function definir(string $id): bool;

    /** Tranca a linha da empresa ate ao fim da transaccao (versoes das medidas). */
    public function trancar(string $id): void;

    /** O filtro dos modelos do plugin: o escopo global 'tenant'. */
    public function escopo(Builder $consulta): void;

    /** Preenche a coluna da empresa num modelo novo que nao a trouxe. */
    public function preencher(Model $modelo): void;
}
