<?php

declare(strict_types=1);

use Filament\Reports\Ligadores\Omissao\EmpresaUnica;
use Filament\Reports\Mail\RelatorioAgendado;
use Filament\Reports\Models\AgendamentoDeRelatorio;
use Filament\Reports\Models\CorridaDeRelatorio;
use Filament\Reports\Servicos\ServicoDeCorridas;
use Filament\Reports\Tests\Support\Cenario;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function (): void {
    Storage::fake('reports-test');
    config()->set('reports.disco', 'reports-test');
});

it('uma corrida gera o PDF e o Excel no disco do ligador Ficheiros, na pasta da empresa', function (): void {
    $quem = Cenario::conta();
    $this->actingAs($quem);
    Cenario::vendas();
    $relatorio = Cenario::relatorio($quem);

    $corridas = app(ServicoDeCorridas::class);
    $pdf = $corridas->lancarEProcessar($relatorio, 'pdf', (int) $quem->getKey());
    $xlsx = $corridas->lancarEProcessar($relatorio, 'xlsx', (int) $quem->getKey());

    expect($pdf->estado)->toBe(CorridaDeRelatorio::CONCLUIDA, (string) $pdf->erro)
        ->and($xlsx->estado)->toBe(CorridaDeRelatorio::CONCLUIDA, (string) $xlsx->erro)
        ->and(Storage::disk('reports-test')->exists($pdf->ficheiro))->toBeTrue()
        ->and(Storage::disk('reports-test')->exists($xlsx->ficheiro))->toBeTrue()
        ->and($pdf->ficheiro)->toContain(EmpresaUnica::ID);
});

it('o cabecalho do Excel usa o nome do ligador CabecalhoDosDocumentos', function (): void {
    $quem = Cenario::conta();
    $this->actingAs($quem);
    Cenario::vendas();
    $relatorio = Cenario::relatorio($quem);

    $xlsx = app(ServicoDeCorridas::class)->lancarEProcessar($relatorio, 'xlsx', (int) $quem->getKey());
    $caminho = Storage::disk('reports-test')->path($xlsx->ficheiro);
    $livro = IOFactory::load($caminho);

    expect($livro->getSheet(0)->getCell('A1')->getValue())->toBe('Empresa de Teste');
});

it('reports:run-schedules corre o agendamento vencido e manda o email', function (): void {
    Mail::fake();
    $quem = Cenario::conta();
    Cenario::vendas();
    $relatorio = Cenario::relatorio($quem);

    AgendamentoDeRelatorio::query()->create([
        'relatorio_id' => $relatorio->getKey(),
        'criado_por' => $quem->getKey(),
        'frequencia' => ['tipo' => AgendamentoDeRelatorio::DIARIA, 'hora' => '00:00'],
        'formato' => 'pdf',
        'destinatarios' => ['direccao@exemplo.test'],
        'activo' => true,
    ]);

    $this->artisan('reports:run-schedules')->assertSuccessful();

    expect(CorridaDeRelatorio::query()->where('relatorio_id', $relatorio->getKey())->value('estado'))
        ->toBe(CorridaDeRelatorio::CONCLUIDA);
    Mail::assertSent(RelatorioAgendado::class, fn (RelatorioAgendado $email): bool => $email->hasTo('direccao@exemplo.test'));
});
