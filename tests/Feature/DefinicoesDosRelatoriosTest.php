<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Filament\Reports\Models\DefinicaoDeRelatorios;
use Filament\Reports\Motor\Automatica\FontesAutomaticas;
use Filament\Reports\Pages\CentroDeRelatorios;
use Filament\Reports\Pages\DefinicoesDosRelatorios;
use Filament\Reports\Pages\Relatorios\AssistenteDeRelatorio;
use Filament\Reports\Tests\Support\Cenario;
use Filament\Reports\Tests\Support\Utilizador;
use Livewire\Livewire;

function contaDasDefinicoes(): Utilizador
{
    return Cenario::conta(['View:CentroDeRelatorios', 'Gerir:Relatorio', 'View:DefinicoesDosRelatorios', 'ViewAny:Encomenda', 'ViewAny:Venda']);
}

/** O indice de um ecra no formulario (f0, f1...), pela ordem do menu. */
function indiceDoEcra(string $rotulo): string
{
    $pagina = Livewire::test(DefinicoesDosRelatorios::class);
    $ecras = (fn (): array => $this->ecras())->call($pagina->instance());

    return 'f'.collect($ecras)->search(fn (array $ecra): bool => $ecra['rotulo'] === $rotulo);
}

it('o ecra das definicoes exige a sua permissao, e o centro so mostra o botao a quem a tem', function (): void {
    $sem = Cenario::conta(['View:CentroDeRelatorios', 'Gerir:Relatorio']);
    $this->actingAs($sem)->get(DefinicoesDosRelatorios::getUrl())->assertForbidden();
    $this->get(CentroDeRelatorios::getUrl())->assertOk()->assertDontSee(DefinicoesDosRelatorios::getUrl());

    $com = contaDasDefinicoes();
    $this->actingAs($com)->get(DefinicoesDosRelatorios::getUrl())
        ->assertOk()
        ->assertSee('Usar os ecrãs do painel como fontes')
        ->assertSee('Encomendas')
        ->assertSee('Esconder colunas');
    $this->get(CentroDeRelatorios::getUrl())->assertSee(DefinicoesDosRelatorios::getUrl());
});

it('desligar um ecra e esconder colunas grava a linha da empresa e muda as fontes', function (): void {
    $this->actingAs(contaDasDefinicoes());
    $clientes = indiceDoEcra('Clientes');
    $encomendas = indiceDoEcra('Encomendas');

    Livewire::test(DefinicoesDosRelatorios::class)
        ->set("data.fontes.{$clientes}", false)
        ->set("data.escondidas.{$encomendas}", ['canal', 'nao-existe'])
        ->callAction('guardar')
        ->assertNotified('Definições guardadas');

    $linha = DefinicaoDeRelatorios::query()->sole();

    expect($linha->fontes_desligadas)->toBe(['auto:cliente-de-testes'])
        ->and($linha->colunas_escondidas)->toBe(['auto:encomendas' => ['canal']]);

    app(FontesAutomaticas::class)->esquecer();

    expect(app(FontesAutomaticas::class)->todas()->map->chave()->all())->not->toContain('auto:cliente-de-testes')
        ->and(collect(app(FontesAutomaticas::class)->encontrar('auto:encomendas')->colunas())->pluck('nome')->all())->not->toContain('canal');
});

it('a janela esconder colunas grava logo e recusa colunas que o ecra nao da', function (): void {
    $this->actingAs(contaDasDefinicoes());
    $encomendas = indiceDoEcra('Encomendas');

    $accao = TestAction::make('esconder_'.$encomendas)->schemaComponent('accoes_'.$encomendas, 'form');

    Livewire::test(DefinicoesDosRelatorios::class)
        ->callAction($accao, ['colunas' => ['segredo']])
        ->assertHasActionErrors(['colunas.0'])
        ->callAction($accao, ['colunas' => ['notas']])
        ->assertNotified('Definições guardadas');

    expect(DefinicaoDeRelatorios::query()->sole()->colunas_escondidas)->toBe(['auto:encomendas' => ['notas']]);
});

it('desligar o interruptor geral guarda as escolhas de cada ecra para quando se ligar de novo', function (): void {
    $this->actingAs(contaDasDefinicoes());
    $clientes = indiceDoEcra('Clientes');

    Livewire::test(DefinicoesDosRelatorios::class)
        ->set("data.fontes.{$clientes}", false)
        ->set('data.ligada', false)
        ->callAction('guardar');

    $linha = DefinicaoDeRelatorios::query()->sole();

    expect($linha->fonte_automatica)->toBeFalse()
        ->and($linha->fontes_desligadas)->toBe(['auto:cliente-de-testes']);
});

it('desligada pelo programador: o ecra explica e nao deixa ligar; o Guardar fica so para o cabecalho', function (): void {
    config()->set('reports.fonte_automatica.ligada', false);
    $this->actingAs(contaDasDefinicoes());

    Livewire::test(DefinicoesDosRelatorios::class)
        ->assertSee('A fonte automática está desligada neste sistema.')
        ->assertFormFieldIsDisabled('ligada')
        ->assertActionVisible('guardar');

    config()->set('reports.cabecalho.no_ecra', false);

    Livewire::test(DefinicoesDosRelatorios::class)->assertActionHidden('guardar');
});

it('o assistente mostra as fontes da casa e os ecras agrupados como no menu', function (): void {
    $this->actingAs(contaDasDefinicoes());

    $opcoes = (fn (): array => $this->opcoesDeDominioAgrupadas())->call(Livewire::test(AssistenteDeRelatorio::class)->instance());

    expect(array_keys($opcoes))->toBe(['Fontes da casa', 'Vendas'])
        ->and($opcoes['Fontes da casa'])->toBe(['vendas' => 'Vendas'])
        ->and($opcoes['Vendas'])->toHaveKey('auto:encomendas')
        ->and($opcoes['Vendas']['auto:encomendas'])->toBe('Encomendas · 10 colunas');
});
