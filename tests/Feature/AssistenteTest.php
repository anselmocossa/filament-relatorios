<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Filament\Relatorios\Enums\TipoBlocoRelatorio;
use Filament\Relatorios\Enums\TipoRelatorio;
use Filament\Relatorios\Models\Relatorio;
use Filament\Relatorios\Pages\Relatorios\AssistenteDeRelatorio;
use Filament\Relatorios\Servicos\DesenhadorDeBlocos;
use Filament\Relatorios\Servicos\DTO\BlocoDesenhavel;
use Filament\Relatorios\Tests\Support\Cenario;
use Livewire\Livewire;

it('a tabela de uma fonte simples grava a categoria escolhida no editor', function (): void {
    $quem = Cenario::conta();
    Cenario::vendas();
    $this->actingAs($quem);

    $assistente = Livewire::test(AssistenteDeRelatorio::class)
        ->fillForm([
            'nome' => 'Valor por loja',
            'tipo' => TipoRelatorio::Tabela->value,
            'blocos' => [['tipo' => TipoBlocoRelatorio::Tabela->value]],
        ]);

    $caminho = 'data.blocos.'.array_key_first($assistente->get('data.blocos'));
    $assistente
        ->call('seleccionarFonteDoEditor', $caminho, 'vendas')
        ->call('seleccionarCamposDoEditor', $caminho, ['loja'], ['valor'])
        ->callAction('gravar_rascunho')
        ->assertHasNoErrors();

    $bloco = Relatorio::query()->where('nome', 'Valor por loja')->firstOrFail()->blocos()->firstOrFail();
    $tabela = app(DesenhadorDeBlocos::class)->tabela(BlocoDesenhavel::doModelo($bloco));

    expect($bloco->config['dimensao'])->toBe('loja')
        ->and($bloco->config['dimensoes'])->toBe(['loja'])
        ->and($tabela['rows'])->toHaveCount(2);

    $reaberto = Livewire::test(AssistenteDeRelatorio::class, ['relatorio' => $bloco->relatorio_id]);
    expect(collect($reaberto->get('data.blocos'))->first()['dimensao'])->toBe('loja');
});

it('retirar a coluna da categoria numa fonte simples tira mesmo a categoria', function (): void {
    $quem = Cenario::conta();
    $this->actingAs($quem);

    $assistente = Livewire::test(AssistenteDeRelatorio::class)
        ->fillForm([
            'nome' => 'Valor total',
            'tipo' => TipoRelatorio::Tabela->value,
            'blocos' => [['tipo' => TipoBlocoRelatorio::Tabela->value]],
        ]);

    $caminho = 'data.blocos.'.array_key_first($assistente->get('data.blocos'));
    $assistente
        ->call('seleccionarFonteDoEditor', $caminho, 'vendas')
        ->call('seleccionarCamposDoEditor', $caminho, ['loja'], ['valor'])
        ->callAction(TestAction::make('delete')
            ->schemaComponent(substr($caminho, strlen('data.')).'.reordenacao_de_colunas')
            ->arguments(['item' => sha1('dimensao')]))
        ->assertSet($caminho.'.dimensao', null)
        ->assertSet($caminho.'.dimensoes', [])
        ->callAction('gravar_rascunho')
        ->assertHasNoErrors();

    $bloco = Relatorio::query()->where('nome', 'Valor total')->firstOrFail()->blocos()->firstOrFail();

    expect($bloco->config['dimensao'])->toBeNull()
        ->and($bloco->config['dimensoes'])->toBe([])
        ->and($bloco->config['colunas'])->toBe(['valor']);
});

it('as ajudas do assistente usam os campos da fonte e nao os do Escola', function (): void {
    $quem = Cenario::conta();
    $this->actingAs($quem);

    $assistente = Livewire::test(AssistenteDeRelatorio::class)
        ->assertDontSee('Alunos por sexo')
        ->fillForm([
            'nome' => 'Valor por loja',
            'tipo' => TipoRelatorio::Tabela->value,
            'blocos' => [['tipo' => TipoBlocoRelatorio::Tabela->value]],
        ]);

    $caminho = 'data.blocos.'.array_key_first($assistente->get('data.blocos'));
    $assistente
        ->call('seleccionarFonteDoEditor', $caminho, 'vendas')
        ->call('seleccionarCamposDoEditor', $caminho, ['loja'], ['valor'])
        ->set($caminho.'.ranking', true)
        ->assertSee('Com «Mes», recomeça em 1.º em cada mes.')
        ->assertDontSee('em cada turma')
        ->assertDontSee('capacidade - turmas');
});

it('mudar o tipo do relatorio para grafico ou tabela cria o bloco com todos os campos', function (string $tipo): void {
    $this->actingAs(Cenario::conta());

    // No browser, um campo do bloco sem chave no estado nao se liga ao
    // Livewire (Entangle Error): a fonte escolhida nunca chegava ao servidor
    // e a categoria ficava bloqueada.
    $bloco = collect(Livewire::test(AssistenteDeRelatorio::class)
        ->set('data.tipo', $tipo)
        ->get('data.blocos'))->first();

    expect($bloco)->toBeArray()
        ->and($bloco)->toHaveKeys(['titulo', 'dominio', 'dimensao', 'metrica']);

    if ($tipo === TipoRelatorio::Grafico->value) {
        expect($bloco)->toHaveKeys(['metrica_secundaria', 'ordenar_grafico']);
    }
})->with([TipoRelatorio::Grafico->value, TipoRelatorio::Tabela->value]);
