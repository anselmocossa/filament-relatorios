<?php

declare(strict_types=1);

use Filament\Relatorios\Enums\TipoBlocoRelatorio;
use Filament\Relatorios\Models\BlocoDeRelatorio;
use Filament\Relatorios\Tests\Support\Cenario;
use Filament\Relatorios\Widgets\TabelaDoRelatorio;
use Livewire\Livewire;

/*
| O gestor de colunas do Filament, montado dentro do assistente (tabela de
| pre-visualizacao embutida num passo do wizard), enchia o console com
| «column is not defined». Na pre-visualizacao as colunas escolhem-se no
| formulario: a tabela sai sem gestor. No relatorio gravado o gestor fica.
*/

it('a tabela da pre-visualizacao nao tem gestor de colunas', function (): void {
    $this->actingAs(Cenario::conta());
    Cenario::vendas();

    $tabela = Livewire::test(TabelaDoRelatorio::class, ['configuracao' => [
        'dominio' => 'vendas',
        'tipo' => TipoBlocoRelatorio::Tabela->value,
        'config' => ['dimensao' => 'loja', 'colunas' => ['valor']],
    ]])->instance()->getTable();

    expect($tabela->getColumns())->not->toBeEmpty()
        ->and($tabela->hasToggleableColumns())->toBeFalse();
});

it('a tabela do relatorio gravado mantem o gestor de colunas', function (): void {
    $quem = Cenario::conta();
    Cenario::vendas();
    $relatorio = Cenario::relatorio($quem);
    $this->actingAs($quem);

    $bloco = BlocoDeRelatorio::query()->create([
        'relatorio_id' => $relatorio->getKey(),
        'ordem' => 1,
        'tipo' => TipoBlocoRelatorio::Tabela,
        'dominio' => 'vendas',
        'titulo' => 'Valor por loja',
        'config' => ['dimensao' => 'loja', 'colunas' => ['valor']],
    ]);

    $tabela = Livewire::test(TabelaDoRelatorio::class, ['bloco' => $bloco->getKey()])->instance()->getTable();

    expect($tabela->getColumns())->not->toBeEmpty()
        ->and($tabela->hasToggleableColumns())->toBeTrue();
});
