<?php

declare(strict_types=1);

use Filament\Reports\Enums\TipoBlocoRelatorio;
use Filament\Reports\Ligadores\Omissao\EmpresaUnica;
use Filament\Reports\Mail\RelatorioAgendado;
use Filament\Reports\Models\AgendamentoDeRelatorio;
use Filament\Reports\Models\BlocoDeRelatorio;
use Filament\Reports\Models\CorridaDeRelatorio;
use Filament\Reports\Models\Relatorio;
use Filament\Reports\Servicos\ServicoDeCorridas;
use Filament\Reports\Tests\Support\Cenario;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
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

/**
 * Corre a exportacao em PDF e devolve o que chegou a vista do PDF.
 *
 * @return array<string, mixed>
 */
function dadosDoPdf(object $teste, Relatorio $relatorio, int $quem): array
{
    $dados = [];
    View::composer('reports::pdf.relatorio', function (Illuminate\View\View $vista) use (&$dados): void {
        $dados = $vista->getData();
    });

    $pdf = app(ServicoDeCorridas::class)->lancarEProcessar($relatorio, 'pdf', $quem);
    $teste->assertSame(CorridaDeRelatorio::CONCLUIDA, $pdf->estado, (string) $pdf->erro);

    return $dados;
}

it('o PDF corta cada tabela no tecto reports.linhas_no_pdf e avisa que a lista completa esta no Excel', function (): void {
    config()->set('reports.linhas_no_pdf', 1);
    $quem = Cenario::conta();
    $this->actingAs($quem);
    Cenario::vendas();
    $relatorio = Cenario::relatorio($quem);
    BlocoDeRelatorio::query()->create([
        'relatorio_id' => $relatorio->getKey(),
        'ordem' => 1,
        'tipo' => TipoBlocoRelatorio::Tabela,
        'dominio' => 'vendas',
        'titulo' => 'Vendas por loja',
        'config' => ['dimensao' => 'loja', 'dimensoes' => ['loja'], 'colunas' => ['valor']],
    ]);

    $dados = dadosDoPdf($this, $relatorio->fresh('blocos'), (int) $quem->getKey());
    $tabela = collect($dados['blocos'])->firstWhere('tipo', TipoBlocoRelatorio::Tabela->value);

    expect($tabela['rows'])->toHaveCount(1)
        ->and($tabela['cortado'] ?? false)->toBeTrue()
        ->and(view('reports::pdf.relatorio', $dados)->render())
        ->toContain('Primeiras 1 linhas. A lista completa está na exportação em Excel.');

    $xlsx = app(ServicoDeCorridas::class)->lancarEProcessar($relatorio, 'xlsx', (int) $quem->getKey());
    $celulas = collect(IOFactory::load(Storage::disk('reports-test')->path($xlsx->ficheiro))->getAllSheets())
        ->flatMap(fn ($folha): array => array_merge(...$folha->toArray()));

    expect($celulas)->toContain('Baixa')->toContain('Matola');
});

it('o cabecalho do PDF so leva a linha do autor quando o relatorio tem autor', function (): void {
    $quem = Cenario::conta();
    $this->actingAs($quem);
    Cenario::vendas();
    $relatorio = Cenario::relatorio($quem);

    $comAutor = dadosDoPdf($this, $relatorio, (int) $quem->getKey());
    $relatorio->forceFill(['criado_por' => null])->save();
    $semAutor = dadosDoPdf($this, $relatorio->fresh('blocos'), (int) $quem->getKey());

    expect(view('reports::pdf.relatorio', $comAutor)->render())->toContain('Autor: Ana')
        ->and($semAutor['relatorio']['autor'])->toBeNull()
        ->and(view('reports::pdf.relatorio', $semAutor)->render())->not->toContain('Autor:');
});
