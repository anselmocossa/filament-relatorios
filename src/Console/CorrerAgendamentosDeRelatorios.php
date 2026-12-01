<?php

declare(strict_types=1);

namespace Filament\Relatorios\Console;

use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Relatorios\Ligadores\Empresa;
use Filament\Relatorios\Mail\RelatorioAgendado;
use Filament\Relatorios\Models\AgendamentoDeRelatorio;
use Filament\Relatorios\Models\CorridaDeRelatorio;
use Filament\Relatorios\Models\Relatorio;
use Filament\Relatorios\Motor\RegistoDeDominios;
use Filament\Relatorios\Servicos\ServicoDeCorridas;
use Filament\Relatorios\Tempo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Dispara os agendamentos vencidos e envia o relatorio por email. Corre a
 * cada cinco minutos.
 *
 * Isolamento por agendamento: um a rebentar NUNCA para os outros, por isso o
 * try/catch e por linha e nunca deixa escapar uma excepcao do ciclo.
 *
 * "Vencido" compara sempre a hora de Maputo com a hora gravada; a ultima
 * corrida grava-se em UTC e so se converte no momento da comparacao, nunca
 * convertida na base, o que evitaria disparar duas vezes no mesmo dia so
 * porque o comando corre de cinco em cinco minutos.
 *
 * Falha fechada: antes de gerar seja o que for, confirma-se que quem criou o
 * agendamento ainda tem acesso a TODOS os dominios do relatorio; se nao tem,
 * o agendamento pausa e avisa por notificacao na aplicacao, nunca por email,
 * porque o motivo da pausa e precisamente nao se confiar no acesso dessa
 * conta.
 */
final class CorrerAgendamentosDeRelatorios extends Command
{
    protected $signature = 'relatorios:correr-agendamentos';

    protected $description = 'Dispara os agendamentos de relatório vencidos: gera a corrida e envia por email.';

    public function handle(ServicoDeCorridas $corridas, RegistoDeDominios $registo): int
    {
        $agora = Tempo::agora();

        $agendamentos = AgendamentoDeRelatorio::query()
            ->withoutGlobalScope('tenant')
            ->where('activo', true)
            ->with(['autor'])
            ->get();

        $disparados = 0;

        foreach ($agendamentos as $agendamento) {
            try {
                if (! $this->estaVencido($agendamento, $agora)) {
                    continue;
                }

                if ($this->processar($agendamento, $corridas, $registo)) {
                    $disparados++;
                }
            } catch (Throwable $e) {
                Log::error('[Relatórios] Falha ao processar um agendamento.', [
                    'agendamento' => $agendamento->getKey(),
                    'relatorio' => $agendamento->relatorio_id,
                    'erro' => $e->getMessage(),
                ]);
            }
        }

        $this->info("{$disparados} agendamento(s) processado(s).");

        return self::SUCCESS;
    }

    private function estaVencido(AgendamentoDeRelatorio $agendamento, CarbonImmutable $agora): bool
    {
        $frequencia = (array) $agendamento->frequencia;
        $hora = (string) ($frequencia['hora'] ?? '00:00');

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hora, $m) !== 1) {
            return false;
        }

        $horaDeHoje = $agora->setTime((int) $m[1], (int) $m[2], 0);

        if ($agora->lt($horaDeHoje)) {
            return false;
        }

        $diaCerto = match ((string) ($frequencia['tipo'] ?? '')) {
            AgendamentoDeRelatorio::DIARIA => true,
            AgendamentoDeRelatorio::SEMANAL => $agora->dayOfWeek === (int) ($frequencia['dia'] ?? 1),
            AgendamentoDeRelatorio::MENSAL => $agora->day === (int) ($frequencia['dia'] ?? 1),
            default => false,
        };

        if (! $diaCerto) {
            return false;
        }

        return $this->naoCorreuDesde($agendamento, $horaDeHoje);
    }

    /**
     * Sem isto, um agendamento diario das 08:00 disparava outra vez as 08:05,
     * as 08:10 e por ai fora ate a meia-noite.
     */
    private function naoCorreuDesde(AgendamentoDeRelatorio $agendamento, CarbonImmutable $horaDeHoje): bool
    {
        if ($agendamento->ultima_corrida_em === null) {
            return true;
        }

        return Tempo::em($agendamento->ultima_corrida_em)->lt($horaDeHoje);
    }

    private function processar(AgendamentoDeRelatorio $agendamento, ServicoDeCorridas $corridas, RegistoDeDominios $registo): bool
    {
        $dono = $agendamento->autor;

        if ($dono === null || ! app(Empresa::class)->definir((string) $agendamento->tenant_id)) {
            return false;
        }

        // O comando passa por todas as escolas numa corrida: sem repor a
        // escola e a conta a cada agendamento, a autorizacao do dominio
        // respondia sempre com o contexto do agendamento anterior.
        Auth::onceUsingId($dono->getAuthIdentifier());

        $relatorio = Relatorio::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $agendamento->tenant_id)
            ->where('id', $agendamento->relatorio_id)
            ->with(['blocos', 'autor'])
            ->first();

        if ($relatorio === null) {
            return false;
        }

        // Fonte automatica desligada: o agendamento nao corre neste dia e fica
        // o motivo; volta sozinho quando a fonte se ligar de novo (nao pausa).
        $desligadas = $relatorio->blocos->pluck('dominio')->filter()->unique()
            ->filter(fn (string $chave): bool => $registo->desligada($chave));

        if ($desligadas->isNotEmpty()) {
            $agendamento->update(['ultima_corrida_em' => now(), 'pausado_motivo' => 'A fonte deste relatório está desligada.']);

            Log::info('[Relatórios] Agendamento sem correr: a fonte do relatório está desligada.', [
                'agendamento' => $agendamento->getKey(),
                'fontes' => $desligadas->values()->all(),
            ]);

            return false;
        }

        if (! $this->donoAindaTemAcesso($relatorio, $registo, $dono)) {
            $motivo = 'Deixou de ter acesso a uns dados usados por este relatório.';

            $agendamento->update(['activo' => false, 'pausado_motivo' => $motivo]);

            Notification::make()
                ->title('Agendamento de relatório parado')
                ->body("«{$relatorio->nome}»: {$motivo}")
                ->warning()
                ->sendToDatabase($dono);

            return true;
        }

        $corrida = $corridas->lancarEProcessar(
            $relatorio,
            $agendamento->formato,
            (int) $dono->getAuthIdentifier(),
        );

        $agendamento->update(['ultima_corrida_em' => now(), 'pausado_motivo' => null]);

        if ($corrida->estado !== CorridaDeRelatorio::CONCLUIDA) {
            Notification::make()
                ->title('Falha ao gerar o relatório agendado')
                ->body("«{$relatorio->nome}»: ".($corrida->erro ?? 'motivo desconhecido'))
                ->danger()
                ->sendToDatabase($dono);

            return true;
        }

        foreach ((array) $agendamento->destinatarios as $destinatario) {
            if (is_string($destinatario) && $destinatario !== '') {
                Mail::to($destinatario)->send(new RelatorioAgendado($relatorio, $corrida));
            }
        }

        return true;
    }

    private function donoAindaTemAcesso(Relatorio $relatorio, RegistoDeDominios $registo, mixed $dono): bool
    {
        $dominios = $relatorio->blocos
            ->pluck('dominio')
            ->filter(fn (?string $chave): bool => filled($chave))
            ->unique();

        foreach ($dominios as $chave) {
            $dominio = $registo->encontrar($chave);

            if ($dominio === null || ! $registo->pode($dono, $dominio)) {
                return false;
            }
        }

        return true;
    }
}
