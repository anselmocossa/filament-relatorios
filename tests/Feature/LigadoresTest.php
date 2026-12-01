<?php

declare(strict_types=1);

use Filament\Reports\Enums\DisponibilidadeRelatorio;
use Filament\Reports\Ligadores\CabecalhoDosDocumentos;
use Filament\Reports\Ligadores\Empresa;
use Filament\Reports\Ligadores\Modulos;
use Filament\Reports\Ligadores\Omissao\EmpresaUnica;
use Filament\Reports\Ligadores\RegraDeAprovacao;
use Filament\Reports\Models\Relatorio;
use Filament\Reports\Tests\Support\SoUmModulo;
use Illuminate\Database\QueryException;

it('sem nada ligado ha uma empresa unica, todos os modulos e o nome da aplicacao no cabecalho', function (): void {
    $empresa = app(Empresa::class);

    expect($empresa)->toBeInstanceOf(EmpresaUnica::class)
        ->and($empresa->actual())->toBe(EmpresaUnica::ID)
        ->and(app(Modulos::class)->activo('qualquer'))->toBeTrue()
        ->and(app(CabecalhoDosDocumentos::class)->nome($empresa->id()))->toBe('Empresa de Teste')
        ->and(app(RegraDeAprovacao::class)->disponivel())->toBeFalse();
});

it('um ligador posto na configuracao substitui a omissao', function (): void {
    config()->set('reports.ligadores.Modulos', SoUmModulo::class);
    app()->forgetInstance(Modulos::class);

    expect(app(Modulos::class))->toBeInstanceOf(SoUmModulo::class)
        ->and(app(Modulos::class)->activo('vendas'))->toBeTrue()
        ->and(app(Modulos::class)->activo('stock'))->toBeFalse();
});

it('um relatorio novo fica na empresa unica', function (): void {
    $relatorio = Relatorio::query()->create(['nome' => 'Vendas do mes']);

    expect($relatorio->tenant_id)->toBe(EmpresaUnica::ID);
});

it('a base aceita a disponibilidade por papeis e recusa valores fora da lista', function (): void {
    $relatorio = Relatorio::query()->create([
        'nome' => 'So para a direccao',
        'disponibilidade' => DisponibilidadeRelatorio::Papeis,
        'papeis_visiveis' => [1],
    ]);

    expect($relatorio->fresh()->disponibilidade)->toBe(DisponibilidadeRelatorio::Papeis);

    // Num savepoint: a violacao nao estraga a transaccao do teste.
    expect(fn () => DB::transaction(fn () => DB::table('relatorios')->where('id', $relatorio->id)->update(['disponibilidade' => 'todos'])))
        ->toThrow(QueryException::class);
});
