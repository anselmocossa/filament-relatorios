<?php

declare(strict_types=1);

use Filament\Relatorios\Ligadores\Omissao\EmpresaUnica;
use Filament\Relatorios\Mail\RelatorioAgendado;
use Filament\Relatorios\Models\AgendamentoDeRelatorio;
use Filament\Relatorios\Models\CorridaDeRelatorio;
use Filament\Relatorios\Servicos\ServicoDeCorridas;
use Filament\Relatorios\Tests\Support\Cenario;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function (): void {
    Storage::fake('relatorios-teste');
    config()->set('relatorios.disco', 'relatorios-teste');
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
        ->and(Storage::disk('relatorios-teste')->exists($pdf->ficheiro))->toBeTrue()
        ->and(Storage::disk('relatorios-teste')->exists($xlsx->ficheiro))->toBeTrue()
        ->and($pdf->ficheiro)->toContain(EmpresaUnica::ID);
});

it('o cabecalho do Excel usa o nome do ligador CabecalhoDosDocumentos', function (): void {
    $quem = Cenario::conta();
    $this->actingAs($quem);
    Cenario::vendas();
    $relatorio = Cenario::relatorio($quem);

    $xlsx = app(ServicoDeCorridas::class)->lancarEProcessar($relatorio, 'xlsx', (int) $quem->getKey());
    $caminho = Storage::disk('relatorios-teste')->path($xlsx->ficheiro);
    $livro = IOFactory::load($caminho);

    expect($livro->getSheet(0)->getCell('A1')->getValue())->toBe('Empresa de Teste');
});

it('relatorios:correr-agendamentos corre o agendamento vencido e manda o email', function (): void {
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

    $this->artisan('relatorios:correr-agendamentos')->assertSuccessful();

    expect(CorridaDeRelatorio::query()->where('relatorio_id', $relatorio->getKey())->value('estado'))
        ->toBe(CorridaDeRelatorio::CONCLUIDA);
    Mail::assertSent(RelatorioAgendado::class, fn (RelatorioAgendado $email): bool => $email->hasTo('direccao@exemplo.test'));
});
