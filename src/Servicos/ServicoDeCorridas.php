<?php

declare(strict_types=1);

namespace Filament\Relatorios\Servicos;

use Filament\Relatorios\Jobs\GerarCorridaDeRelatorio;
use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Models\CorridaDeRelatorio;
use Filament\Relatorios\Models\Relatorio;
use Filament\Relatorios\Textos;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * O ponto unico por onde se lanca uma execucao que da ficheiro.
 *
 * `lancar()` so grava a corrida na fila e despacha o trabalho. `processar()`
 * e o corpo REAL: o trabalho chama-o, e o agendamento chama-o DIRECTAMENTE,
 * porque precisa do ficheiro pronto na mesma corrida para o anexar ao email
 * (despachar para a fila arriscava o worker e o agendador processarem a
 * mesma corrida duas vezes).
 */
final class ServicoDeCorridas
{
    public function __construct(
        private readonly ServicoDeExportacao $exportacao,
    ) {}

    /** @param  array{de?: string|null, ate?: string|null}|null  $opcoes */
    public function lancar(Relatorio $relatorio, string $formato, ?int $quem, ?array $opcoes = null): CorridaDeRelatorio
    {
        $corrida = $this->criar($relatorio, $formato, $quem, $opcoes);

        GerarCorridaDeRelatorio::dispatch($corrida->getKey());

        return $corrida;
    }

    /**
     * Usado pelo agendamento: cria e PROCESSA ja, na mesma chamada.
     *
     * @param  array{de?: string|null, ate?: string|null}|null  $opcoes
     */
    public function lancarEProcessar(Relatorio $relatorio, string $formato, ?int $quem, ?array $opcoes = null): CorridaDeRelatorio
    {
        $corrida = $this->criar($relatorio, $formato, $quem, $opcoes);

        return $this->processar($corrida->getKey());
    }

    /**
     * O corpo da execucao: recarrega a corrida SEM scope (o worker nao herda
     * a escola de nenhum pedido), repoe a escola e as permissoes de quem a
     * lancou, e so entao gera o ficheiro.
     *
     * Falha fechada: um dominio sem autorizacao faz o desenhador lancar, e a
     * corrida acaba falhada com o motivo, nunca uma excepcao a escapar para o
     * worker.
     */
    public function processar(string $id): CorridaDeRelatorio
    {
        $corrida = CorridaDeRelatorio::query()->withoutGlobalScope('tenant')->findOrFail($id);

        if ($corrida->terminou()) {
            return $corrida;
        }

        if (! app(Empresa::class)->definir((string) $corrida->tenant_id)) {
            return $this->falhar($corrida, 'A '.Textos::empresa().' deste relatório já não existe.');
        }

        if ($corrida->criado_por === null) {
            return $this->falhar($corrida, 'Execução sem quem a lançou.');
        }

        Auth::onceUsingId($corrida->criado_por);

        if (auth()->user() === null) {
            return $this->falhar($corrida, 'A conta que lançou esta execução já não existe ou foi bloqueada.');
        }

        $corrida->forceFill(['estado' => CorridaDeRelatorio::A_CORRER, 'comecou_em' => now()])->save();

        try {
            $relatorio = Relatorio::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $corrida->tenant_id)
                ->with(['blocos', 'autor'])
                ->findOrFail($corrida->relatorio_id);

            $caminho = $corrida->formato === CorridaDeRelatorio::XLSX
                ? $this->exportacao->paraExcel($relatorio, $corrida)
                : $this->exportacao->paraPdf($relatorio, $corrida);

            $corrida->forceFill([
                'estado' => CorridaDeRelatorio::CONCLUIDA,
                'ficheiro' => $caminho,
                'terminou_em' => now(),
            ])->save();
        } catch (Throwable $e) {
            return $this->falhar($corrida, $e->getMessage());
        }

        return $corrida->fresh();
    }

    /** @param  array{de?: string|null, ate?: string|null}|null  $opcoes */
    private function criar(Relatorio $relatorio, string $formato, ?int $quem, ?array $opcoes): CorridaDeRelatorio
    {
        $formato = in_array($formato, [CorridaDeRelatorio::PDF, CorridaDeRelatorio::XLSX], true)
            ? $formato
            : CorridaDeRelatorio::PDF;

        return CorridaDeRelatorio::create([
            'tenant_id' => $relatorio->tenant_id,
            'relatorio_id' => $relatorio->getKey(),
            'criado_por' => $quem,
            'estado' => CorridaDeRelatorio::NA_FILA,
            'formato' => $formato,
            'opcoes' => $opcoes,
        ]);
    }

    private function falhar(CorridaDeRelatorio $corrida, string $motivo): CorridaDeRelatorio
    {
        $corrida->forceFill([
            'estado' => CorridaDeRelatorio::FALHADA,
            'erro' => $motivo,
            'terminou_em' => now(),
        ])->save();

        return $corrida->fresh();
    }
}
