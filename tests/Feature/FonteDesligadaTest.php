<?php

declare(strict_types=1);

use Filament\Relatorios\Enums\DisponibilidadeRelatorio;
use Filament\Relatorios\Enums\TipoBlocoRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Models\AgendamentoDeRelatorio;
use Filament\Relatorios\Models\BlocoDeRelatorio;
use Filament\Relatorios\Models\CorridaDeRelatorio;
use Filament\Relatorios\Models\Relatorio;
use Filament\Relatorios\Motor\Automatica\DefinicoesDaFonte;
use Filament\Relatorios\Motor\Excepcoes\FonteDesligada;
use Filament\Relatorios\Motor\RegistoDeDominios;
use Filament\Relatorios\Pages\CentroDeRelatorios;
use Filament\Relatorios\Pages\Relatorios\AssistenteDeRelatorio;
use Filament\Relatorios\Pages\Relatorios\Centro\TabelaDoCentro;
use Filament\Relatorios\Pages\Relatorios\VerRelatorio;
use Filament\Relatorios\Tests\Support\Automatica\Encomenda;
use Filament\Relatorios\Tests\Support\Cenario;
use Filament\Relatorios\Tests\Support\Utilizador;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

function relatorioDasEncomendas(Utilizador $quem): Relatorio
{
    $relatorio = Relatorio::query()->create([
        'criado_por' => $quem->getKey(),
        'nome' => 'Encomendas por estado',
        'tipo' => TipoRelatorio::Painel,
        'disponibilidade' => DisponibilidadeRelatorio::Instituicao,
        'estado' => Relatorio::PUBLICADO,
    ]);

    BlocoDeRelatorio::query()->create([
        'relatorio_id' => $relatorio->getKey(),
        'ordem' => 0,
        'tipo' => TipoBlocoRelatorio::Grafico,
        'dominio' => 'auto:encomendas',
        'titulo' => 'Encomendas por estado',
        'config' => ['dimensao' => 'estado', 'metrica' => 'contagem', 'conta' => 'contar', 'feitio' => 'coluna'],
    ]);

    return $relatorio->fresh('blocos');
}

function desligarAsEncomendas(): void
{
    app(DefinicoesDaFonte::class)->gravar(true, ['auto:encomendas'], []);
    app(RegistoDeDominios::class)->esquecer();
}

it('o centro mostra o relatorio com a fonte desligada, com o aviso e sem Abrir', function (): void {
    $quem = Cenario::conta(['View:CentroDeRelatorios', 'ViewAny:Encomenda', 'Gerir:Relatorio']);
    $relatorio = relatorioDasEncomendas($quem);
    desligarAsEncomendas();

    $this->actingAs($quem);

    Livewire::test(TabelaDoCentro::class)
        ->assertCanSeeTableRecords([$relatorio])
        ->assertSee('Encomendas: fonte desligada')
        ->assertTableActionHidden('abrir', $relatorio)
        ->assertTableActionHidden('editar', $relatorio)
        ->assertTableActionHidden('duplicar', $relatorio)
        ->assertTableActionVisible('apagar', $relatorio);

    expect(fn () => app(RegistoDeDominios::class)->exigir('auto:encomendas', $quem))->toThrow(FonteDesligada::class);

    $this->get(VerRelatorio::getUrl(['relatorio' => $relatorio->getKey()]))->assertRedirect(CentroDeRelatorios::getUrl());
    $this->get(AssistenteDeRelatorio::getUrl(['relatorio' => $relatorio->getKey()]))->assertRedirect(CentroDeRelatorios::getUrl());
});

it('quem nao abre o ecra nunca ve o relatorio, ligado ou desligado', function (): void {
    $autor = Cenario::conta(['View:CentroDeRelatorios', 'ViewAny:Encomenda']);
    $relatorio = relatorioDasEncomendas($autor);
    $outro = Utilizador::query()->create(['name' => 'Rui', 'email' => 'rui@exemplo.test']);
    $outro->givePermissionTo('View:CentroDeRelatorios');

    $this->actingAs($outro);
    Livewire::test(TabelaDoCentro::class)->assertCanNotSeeTableRecords([$relatorio]);

    desligarAsEncomendas();
    Livewire::test(TabelaDoCentro::class)->assertCanNotSeeTableRecords([$relatorio]);
});

it('com a fonte ligada de novo o relatorio volta a abrir sem mexer em nada', function (): void {
    $quem = Cenario::conta(['View:CentroDeRelatorios', 'ViewAny:Encomenda', 'Gerir:Relatorio']);
    $relatorio = relatorioDasEncomendas($quem);
    desligarAsEncomendas();

    app(DefinicoesDaFonte::class)->gravar(true, [], []);
    app(RegistoDeDominios::class)->esquecer();

    $this->actingAs($quem);

    Livewire::test(TabelaDoCentro::class)
        ->assertTableActionVisible('abrir', $relatorio)
        ->assertTableActionVisible('editar', $relatorio);
    $this->get(VerRelatorio::getUrl(['relatorio' => $relatorio->getKey()]))->assertOk()->assertSee('Encomendas por estado');
    $this->get(AssistenteDeRelatorio::getUrl(['relatorio' => $relatorio->getKey()]))->assertOk();
});

it('o agendamento com a fonte desligada nao corre, diz porque e volta quando se liga', function (): void {
    Mail::fake();
    $quem = Cenario::conta(['View:CentroDeRelatorios', 'ViewAny:Encomenda']);
    Encomenda::query()->create(['codigo' => 'E1', 'estado' => 'paga', 'total' => 10, 'quantidade' => 1, 'numero' => 1]);
    $relatorio = relatorioDasEncomendas($quem);
    $agendamento = AgendamentoDeRelatorio::query()->create([
        'relatorio_id' => $relatorio->getKey(),
        'criado_por' => $quem->getKey(),
        'frequencia' => ['tipo' => AgendamentoDeRelatorio::DIARIA, 'hora' => '00:00'],
        'formato' => 'xlsx',
        'destinatarios' => ['direccao@exemplo.test'],
        'activo' => true,
    ]);
    desligarAsEncomendas();

    $this->artisan('relatorios:correr-agendamentos')->assertSuccessful();

    expect(CorridaDeRelatorio::query()->where('relatorio_id', $relatorio->getKey())->count())->toBe(0)
        ->and($agendamento->fresh()->activo)->toBeTrue()
        ->and($agendamento->fresh()->pausado_motivo)->toBe('A fonte deste relatório está desligada.');

    app(DefinicoesDaFonte::class)->gravar(true, [], []);
    $agendamento->update(['ultima_corrida_em' => null]);

    $this->artisan('relatorios:correr-agendamentos')->assertSuccessful();

    expect(CorridaDeRelatorio::query()->where('relatorio_id', $relatorio->getKey())->value('estado'))->toBe(CorridaDeRelatorio::CONCLUIDA)
        ->and($agendamento->fresh()->pausado_motivo)->toBeNull();
});
