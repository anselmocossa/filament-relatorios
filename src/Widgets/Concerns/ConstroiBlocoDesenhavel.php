<?php

declare(strict_types=1);

namespace Filament\Relatorios\Widgets\Concerns;

use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Models\BlocoDeRelatorio;
use Filament\Relatorios\Servicos\DTO\BlocoDesenhavel;

/**
 * As duas propriedades publicas que os tres widgets de relatorio partilham:
 * o mesmo padrao de instanciacao nos tres.
 *
 * `configuracao` manda sempre sobre `bloco` quando as duas vem preenchidas:
 * o assistente usa sempre `configuracao` (nada esta gravado ainda) e a pagina
 * do relatorio usa sempre `bloco` (o bloco ja existe).
 */
trait ConstroiBlocoDesenhavel
{
    public ?string $bloco = null;

    /** @var array<string, mixed>|null */
    public ?array $configuracao = null;

    protected function blocoDesenhavel(): ?BlocoDesenhavel
    {
        $escola = app(Empresa::class)->actual();

        if ($escola === null) {
            return null;
        }

        if ($this->configuracao !== null) {
            return BlocoDesenhavel::deConfiguracao($escola, $this->configuracao);
        }

        if ($this->bloco === null) {
            return null;
        }

        $linha = BlocoDeRelatorio::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $escola)
            ->find($this->bloco);

        return $linha === null ? null : BlocoDesenhavel::doModelo($linha);
    }
}
