<?php

declare(strict_types=1);

namespace Filament\Reports\Console;

use Filament\Reports\Ligadores\Ficheiros;
use Filament\Reports\Models\CorridaDeRelatorio;
use Filament\Reports\Models\Relatorio;
use Illuminate\Console\Command;

/**
 * Guarda so as ultimas corridas de cada relatorio: as que passam do limite
 * apagam-se, ficheiro e registo. Corre uma vez por dia.
 */
final class PodarCorridasDeRelatorios extends Command
{
    protected $signature = 'reports:prune-runs';

    protected $description = 'Apaga as execuções de relatório além do limite configurado, relatório a relatório.';

    public function handle(): int
    {
        $limite = (int) config('reports.corridas_guardadas', 30);
        $disco = app(Ficheiros::class)->disco();

        $apagadas = 0;

        Relatorio::query()
            ->withoutGlobalScope('tenant')
            ->select('id')
            ->chunkById(100, function ($relatorios) use ($limite, $disco, &$apagadas): void {
                foreach ($relatorios as $relatorio) {
                    $antigas = CorridaDeRelatorio::query()
                        ->withoutGlobalScope('tenant')
                        ->where('relatorio_id', $relatorio->getKey())
                        ->orderByDesc('created_at')
                        ->get()
                        ->slice($limite);

                    foreach ($antigas as $corrida) {
                        if ($corrida->ficheiro !== null && $disco->exists($corrida->ficheiro)) {
                            $disco->delete($corrida->ficheiro);
                        }

                        $corrida->delete();
                        $apagadas++;
                    }
                }
            });

        $this->info("{$apagadas} execução(ões) apagada(s) por retenção.");

        return self::SUCCESS;
    }
}
