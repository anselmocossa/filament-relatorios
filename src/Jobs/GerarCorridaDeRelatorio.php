<?php

declare(strict_types=1);

namespace Filament\Relatorios\Jobs;

use Filament\Relatorios\Servicos\ServicoDeCorridas;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * A execucao do relatorio na fila: um invólucro fino sobre o servico, que e
 * onde vive o corpo real. O agendamento chama o mesmo metodo directamente,
 * sem passar por esta fila.
 */
final class GerarCorridaDeRelatorio implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Generoso: montar um PDF ou um Excel com muitas linhas demora. */
    public int $timeout = 300;

    public function __construct(public readonly string $corrida) {}

    public function handle(ServicoDeCorridas $servico): void
    {
        $servico->processar($this->corrida);
    }
}
