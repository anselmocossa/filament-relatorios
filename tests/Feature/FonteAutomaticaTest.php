<?php

declare(strict_types=1);

use Filament\Relatorios\Ligadores\Omissao\EmpresaUnica;
use Filament\Relatorios\Motor\Automatica\ColunaDoEcra;
use Filament\Relatorios\Motor\Automatica\FonteAutomatica;
use Filament\Relatorios\Motor\Automatica\FontesAutomaticas;
use Filament\Relatorios\Motor\Automatica\LeitorDoRecurso;
use Filament\Relatorios\Motor\DTO\EscolhaDeMetrica;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Motor\DTO\PedidoDeConsulta;
use Filament\Relatorios\Motor\MotorDeConsulta;
use Filament\Relatorios\Motor\RegistoDeDominios;
use Filament\Relatorios\Tests\Support\Automatica\ClienteDeTeste;
use Filament\Relatorios\Tests\Support\Automatica\ClienteDeTesteResource;
use Filament\Relatorios\Tests\Support\Automatica\Encomenda;
use Filament\Relatorios\Tests\Support\Automatica\EncomendaResource;
use Filament\Relatorios\Tests\Support\Automatica\RecursoQueRebenta;
use Filament\Relatorios\Tests\Support\Automatica\VendaResource;
use Filament\Relatorios\Tests\Support\Cenario;

/** @return array<string, ColunaDoEcra> */
function colunasDasEncomendas(): array
{
    return collect(app(LeitorDoRecurso::class)->colunas(EncomendaResource::class))->keyBy('nome')->all();
}

function fonteDasEncomendas(): FonteAutomatica
{
    $fonte = app(FontesAutomaticas::class)->encontrar('auto:encomendas');
    expect($fonte)->toBeInstanceOf(FonteAutomatica::class);

    return $fonte;
}

function encomendasDeTeste(): void
{
    $ana = ClienteDeTeste::query()->create(['nome' => 'Ana']);
    $rui = ClienteDeTeste::query()->create(['nome' => 'Rui']);

    foreach ([
        [$ana, 'paga', 'loja', 100, 2, '2026-03-05 10:00:00'],
        [$ana, 'paga', 'online', 50, 1, '2026-03-28 18:00:00'],
        [$rui, 'nova', 'loja', 70, 4, '2026-04-02 09:00:00'],
    ] as $i => [$cliente, $estado, $canal, $total, $quantidade, $data]) {
        Encomenda::query()->create([
            'cliente_id' => $cliente->id, 'codigo' => 'E'.$i, 'estado' => $estado, 'canal' => $canal,
            'total' => $total, 'quantidade' => $quantidade, 'numero' => $i, 'feita_em' => $data, 'segredo' => 'x',
        ]);
    }
}

it('le as colunas do ecra, pela ordem e com o rotulo do ecra', function (): void {
    expect(array_keys(colunasDasEncomendas()))
        ->toBe(['codigo', 'estado', 'canal', 'cliente.nome', 'total', 'quantidade', 'numero', 'urgente', 'feita_em', 'notas'])
        ->and(colunasDasEncomendas()['cliente.nome']->rotulo)->toBe('Cliente');
});

it('deixa de fora as colunas que o ecra calcula, as escondidas no modelo e as que a base nao tem', function (): void {
    expect(colunasDasEncomendas())->not->toHaveKeys(['origem', 'segredo', 'cliente.morada']);
});

it('classifica cada coluna pelo que pode ser no relatorio', function (): void {
    $papeis = collect(colunasDasEncomendas())->map(fn (ColunaDoEcra $coluna): string => $coluna->papel)->all();

    expect($papeis)->toBe([
        'codigo' => ColunaDoEcra::DETALHE,
        'estado' => ColunaDoEcra::CATEGORIA,
        'canal' => ColunaDoEcra::CATEGORIA,
        'cliente.nome' => ColunaDoEcra::CATEGORIA,
        'total' => ColunaDoEcra::MEDIDA,
        'quantidade' => ColunaDoEcra::MEDIDA,
        'numero' => ColunaDoEcra::DETALHE,
        'urgente' => ColunaDoEcra::CATEGORIA,
        'feita_em' => ColunaDoEcra::DATA,
        'notas' => ColunaDoEcra::CATEGORIA,
    ]);
});

it('a fonte tem a chave, o rotulo, o grupo e o icone do ecra', function (): void {
    Cenario::conta();
    $fonte = fonteDasEncomendas();

    expect($fonte->chave())->toBe('auto:encomendas')
        ->and($fonte->rotulo())->toBe('Encomendas')
        ->and($fonte->grupo())->toBe('Vendas')
        ->and($fonte->icone())->toBe('heroicon-o-shopping-bag')
        ->and($fonte->modelo())->toBe(Encomenda::class);
});

it('a fonte da as categorias, as medidas, as datas e o detalhe', function (): void {
    Cenario::conta();
    $fonte = fonteDasEncomendas();

    expect(array_keys($fonte->dimensoes()))->toContain('estado', 'canal', 'cliente_nome', 'urgente', 'feita_em_mes', 'feita_em_ano')
        ->and($fonte->dimensoes()['estado']->rotuloDe('paga'))->toBe('Paga')
        ->and($fonte->dimensoes()['urgente']->rotuloDe(true))->toBe('Sim')
        ->and($fonte->dimensoes()['cliente_nome']->temRelacao())->toBeTrue()
        ->and(array_keys($fonte->metricas()))->toBe(['contagem', 'total', 'quantidade'])
        ->and($fonte->metricas()['contagem']->agregacoes)->toBe([MetricaDeRelatorio::CONTAR])
        ->and(array_keys($fonte->colunasDeData()))->toBe(['feita_em'])
        ->and(array_keys($fonte->colunasDoDetalhe()))->toBe(['codigo', 'estado', 'canal', 'cliente.nome', 'total', 'quantidade', 'numero', 'urgente', 'feita_em', 'notas']);
});

it('o motor corre a fonte: total e contagem por cliente', function (): void {
    Cenario::conta();
    encomendasDeTeste();

    $linhas = app(MotorDeConsulta::class)->correr(fonteDasEncomendas(), EmpresaUnica::ID, new PedidoDeConsulta(
        dimensao: 'cliente_nome',
        metricas: [new EscolhaDeMetrica('total', MetricaDeRelatorio::SOMA), new EscolhaDeMetrica('contagem', MetricaDeRelatorio::CONTAR)],
    ));

    $porCliente = collect($linhas)->keyBy('dimensao');

    expect((float) $porCliente['Ana']['total'])->toBe(150.0)
        ->and((int) $porCliente['Ana']['contagem'])->toBe(2)
        ->and((float) $porCliente['Rui']['total'])->toBe(70.0);
});

it('o motor agrupa a fonte por mes', function (): void {
    Cenario::conta();
    encomendasDeTeste();

    $linhas = app(MotorDeConsulta::class)->correr(fonteDasEncomendas(), EmpresaUnica::ID, new PedidoDeConsulta(
        dimensao: 'feita_em_mes',
        metricas: [new EscolhaDeMetrica('quantidade', MetricaDeRelatorio::MEDIA)],
    ));

    expect(collect($linhas)->sortBy('dimensao')->pluck('quantidade')->map(fn ($valor): float => round((float) $valor, 2))->values()->all())->toBe([1.5, 4.0]);
});

it('so ve a fonte quem pode abrir o ecra', function (): void {
    $sem = Cenario::conta(['View:CentroDeRelatorios', 'Gerir:Relatorio']);
    $com = Cenario::conta(['View:CentroDeRelatorios', 'Gerir:Relatorio', 'ViewAny:Encomenda']);
    $registo = app(RegistoDeDominios::class);

    expect($registo->disponiveis($sem)->map->chave()->all())->not->toContain('auto:encomendas')
        ->and($registo->disponiveis($com)->map->chave()->all())->toContain('auto:encomendas')
        ->and(fn () => $registo->exigir('auto:encomendas', $sem))->toThrow(Exception::class);
});

it('ordena as fontes pelo menu, com os ecras sem grupo no fim', function (): void {
    $ordem = FontesAutomaticas::pelaOrdemDoMenu([
        new FonteAutomatica(RecursoQueRebenta::class, []),
        new FonteAutomatica(VendaResource::class, []),
        new FonteAutomatica(ClienteDeTesteResource::class, []),
        new FonteAutomatica(EncomendaResource::class, []),
    ]);

    expect(array_map(fn (FonteAutomatica $fonte): string => $fonte->recurso(), $ordem))->toBe([
        ClienteDeTesteResource::class,
        EncomendaResource::class,
        VendaResource::class,
        RecursoQueRebenta::class,
    ])
        ->and($ordem[3]->grupoParaMostrar())->toBe(FonteAutomatica::SEM_GRUPO);
});

it('diz uma coluna no singular', function (): void {
    $uma = new FonteAutomatica(EncomendaResource::class, [
        new ColunaDoEcra('estado', 'Estado', ColunaDoEcra::CATEGORIA, 'estado'),
    ]);

    expect($uma->rotuloComColunas())->toBe('Encomendas · 1 coluna')
        ->and((new FonteAutomatica(EncomendaResource::class, []))->rotuloComColunas())->toBe('Encomendas · 0 colunas');
});
