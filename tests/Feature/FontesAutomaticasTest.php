<?php

declare(strict_types=1);

use Filament\Reports\Ligadores\Empresa;
use Filament\Reports\Ligadores\Omissao\EmpresaUnica;
use Filament\Reports\Motor\Automatica\DefinicoesDaFonte;
use Filament\Reports\Motor\Automatica\FonteAutomatica;
use Filament\Reports\Motor\Automatica\FontesAutomaticas;
use Filament\Reports\Motor\Automatica\LeitorDoRecurso;
use Filament\Reports\Motor\DTO\EscolhaDeMetrica;
use Filament\Reports\Motor\DTO\MetricaDeRelatorio;
use Filament\Reports\Motor\DTO\PedidoDeConsulta;
use Filament\Reports\Motor\Excepcoes\SemAcessoAoDominio;
use Filament\Reports\Motor\MotorDeConsulta;
use Filament\Reports\Motor\RegistoDeDominios;
use Filament\Reports\Tests\Support\Automatica\ClienteDeTeste;
use Filament\Reports\Tests\Support\Automatica\Encomenda;
use Filament\Reports\Tests\Support\Automatica\EncomendaResource;
use Filament\Reports\Tests\Support\Automatica\RecursoQueRebenta;
use Filament\Reports\Tests\Support\Cenario;
use Filament\Reports\Tests\Support\DuasEmpresas;
use Filament\Reports\Tests\Support\Venda;
use Illuminate\Support\Facades\Schema;

/** @return list<string> */
function chavesAutomaticas(): array
{
    app(FontesAutomaticas::class)->esquecer();

    return app(FontesAutomaticas::class)->todas()->map->chave()->all();
}

it('cada ecra do painel com lista e uma fonte, menos os do proprio plugin', function (): void {
    config()->set('reports.dominios', []);

    expect(chavesAutomaticas())->toBe(['auto:encomendas', 'auto:cliente-de-testes', 'auto:vendas']);
});

it('a fonte declarada do mesmo modelo ganha a automatica', function (): void {
    Cenario::conta();

    expect(chavesAutomaticas())->not->toContain('auto:vendas')
        ->and(app(RegistoDeDominios::class)->todos()->map->chave()->all())->toContain('vendas', 'auto:encomendas');
});

it('ligada a false no config: nenhuma fonte automatica', function (): void {
    config()->set('reports.dominios', []);
    config()->set('reports.fonte_automatica.ligada', false);

    expect(chavesAutomaticas())->toBe([]);
});

it('o tecto do config: incluir so uns modelos e excluir outros', function (): void {
    config()->set('reports.dominios', []);
    config()->set('reports.fonte_automatica.modelos.incluir', [Encomenda::class, ClienteDeTeste::class]);

    expect(chavesAutomaticas())->toBe(['auto:encomendas', 'auto:cliente-de-testes']);

    config()->set('reports.fonte_automatica.modelos.excluir', [ClienteDeTeste::class]);

    expect(chavesAutomaticas())->toBe(['auto:encomendas']);
});

it('as colunas escondidas no config nunca saem', function (): void {
    config()->set('reports.dominios', []);
    config()->set('reports.fonte_automatica.colunas_escondidas', ['*' => ['notas'], Encomenda::class => ['canal', 'cliente.nome']]);

    $nomes = collect(app(FontesAutomaticas::class)->encontrar('auto:encomendas')->colunas())->pluck('nome')->all();

    expect($nomes)->not->toContain('notas', 'canal', 'cliente.nome')
        ->and($nomes)->toContain('estado', 'total');
});

it('um ecra cuja tabela nao se monta fica de fora e diz porque', function (): void {
    $leitor = app(LeitorDoRecurso::class);

    expect($leitor->colunas(RecursoQueRebenta::class))->toBeNull()
        ->and($leitor->falhas()[RecursoQueRebenta::class])->toBe('Esta tabela precisa do pedido.');
});

it('os filtros do relatorio correm sobre as colunas do ecra', function (): void {
    Cenario::conta();
    $ana = ClienteDeTeste::query()->create(['nome' => 'Ana']);

    foreach ([['loja', 100], ['online', 50], ['loja', 30]] as $i => [$canal, $total]) {
        Encomenda::query()->create(['cliente_id' => $ana->id, 'codigo' => 'E'.$i, 'estado' => 'paga', 'canal' => $canal, 'total' => $total, 'quantidade' => 1, 'numero' => $i]);
    }

    $linhas = app(MotorDeConsulta::class)->correr(app(FontesAutomaticas::class)->encontrar('auto:encomendas'), EmpresaUnica::ID, new PedidoDeConsulta(
        dimensao: 'cliente_nome',
        metricas: [new EscolhaDeMetrica('total', MetricaDeRelatorio::SOMA)],
        filtrosDoRelatorio: [['type' => 'canal', 'data' => ['operator' => 'equals', 'settings' => ['text' => 'loja']]]],
        filtrosDoBloco: [['type' => 'cliente_nome', 'data' => ['operator' => 'contains', 'settings' => ['text' => 'An']]]],
    ));

    expect($linhas)->toHaveCount(1)
        ->and((float) $linhas[0]['total'])->toBe(130.0);
});

it('numa casa com varias empresas a fonte so le as linhas da empresa pedida', function (): void {
    app()->instance(Empresa::class, new DuasEmpresas);
    config()->set('reports.dominios', []);

    foreach ([[DuasEmpresas::A, 100], [DuasEmpresas::A, 50], [DuasEmpresas::B, 999]] as [$empresa, $valor]) {
        Venda::query()->create(['tenant_id' => $empresa, 'loja' => 'Baixa', 'valor' => $valor, 'quantidade' => 1, 'vendida_em' => '2026-11-10 10:00']);
    }

    $fonte = app(FontesAutomaticas::class)->encontrar('auto:vendas');
    $pedido = new PedidoDeConsulta(dimensao: 'loja', metricas: [new EscolhaDeMetrica('valor', MetricaDeRelatorio::SOMA)]);

    expect((float) app(MotorDeConsulta::class)->correr($fonte, DuasEmpresas::A, $pedido)[0]['valor'])->toBe(150.0)
        ->and((float) app(MotorDeConsulta::class)->correr($fonte, DuasEmpresas::B, $pedido)[0]['valor'])->toBe(999.0);
});

it('exigir recusa a fonte automatica a quem nao abre o ecra e a fonte desligada', function (): void {
    $com = Cenario::conta(['View:CentroDeRelatorios', 'ViewAny:Encomenda']);
    $registo = app(RegistoDeDominios::class);

    expect($registo->exigir('auto:encomendas', $com))->toBeInstanceOf(FonteAutomatica::class);

    config()->set('reports.fonte_automatica.ligada', false);
    $registo->esquecer();

    expect(fn () => $registo->exigir('auto:encomendas', $com))->toThrow(SemAcessoAoDominio::class);
});

it('a empresa desliga a fonte, desliga ecras e esconde colunas, so para ela', function (): void {
    app()->instance(Empresa::class, $empresas = new DuasEmpresas);
    config()->set('reports.dominios', []);
    $definicoes = app(DefinicoesDaFonte::class);

    $definicoes->gravar(true, ['auto:cliente-de-testes'], ['auto:encomendas' => ['canal', 'cliente.nome']]);

    expect(chavesAutomaticas())->toBe(['auto:encomendas', 'auto:vendas'])
        ->and(collect(app(FontesAutomaticas::class)->encontrar('auto:encomendas')->colunas())->pluck('nome')->all())
        ->not->toContain('canal', 'cliente.nome');

    $empresas->definir(DuasEmpresas::B);

    expect(chavesAutomaticas())->toBe(['auto:encomendas', 'auto:cliente-de-testes', 'auto:vendas'])
        ->and(collect(app(FontesAutomaticas::class)->encontrar('auto:encomendas')->colunas())->pluck('nome')->all())
        ->toContain('canal', 'cliente.nome');

    $definicoes->gravar(false, [], []);

    expect(chavesAutomaticas())->toBe([])
        ->and(app(FontesAutomaticas::class)->candidatas()->map->chave()->all())->toHaveCount(3);

    $empresas->definir(DuasEmpresas::A);

    expect(chavesAutomaticas())->toBe(['auto:encomendas', 'auto:vendas']);
});

it('a empresa nunca passa o tecto do programador', function (): void {
    config()->set('reports.dominios', []);
    config()->set('reports.fonte_automatica.modelos.excluir', [ClienteDeTeste::class]);
    config()->set('reports.fonte_automatica.colunas_escondidas', [Encomenda::class => ['notas']]);

    app(DefinicoesDaFonte::class)->gravar(true, [], []);

    expect(chavesAutomaticas())->not->toContain('auto:cliente-de-testes')
        ->and(app(FontesAutomaticas::class)->candidatas()->map->chave()->all())->not->toContain('auto:cliente-de-testes')
        ->and(collect(app(FontesAutomaticas::class)->encontrar('auto:encomendas')->colunas())->pluck('nome')->all())->not->toContain('notas');

    config()->set('reports.fonte_automatica.ligada', false);

    expect(chavesAutomaticas())->toBe([])
        ->and(app(FontesAutomaticas::class)->candidatas())->toHaveCount(0)
        ->and(app(DefinicoesDaFonte::class)->ligada())->toBeFalse();
});

it('sem a tabela das definicoes vale so o config', function (): void {
    config()->set('reports.dominios', []);
    Schema::drop('definicoes_de_relatorios');
    app(DefinicoesDaFonte::class)->esquecer();

    expect(chavesAutomaticas())->toBe(['auto:encomendas', 'auto:cliente-de-testes', 'auto:vendas']);
});

it('as migracoes do plugin correm em SQLite', function (): void {
    config()->set('database.connections.sqlite_das_migracoes', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]);

    $this->artisan('migrate', ['--database' => 'sqlite_das_migracoes', '--path' => realpath(__DIR__.'/../../database/migrations'), '--realpath' => true])
        ->assertSuccessful();

    $esquema = Schema::connection('sqlite_das_migracoes');

    expect($esquema->hasTable('definicoes_de_relatorios'))->toBeTrue()
        ->and($esquema->hasColumn('blocos_relatorio', 'dominio'))->toBeTrue()
        ->and(collect(Schema::getColumns('blocos_relatorio'))->firstWhere('name', 'dominio')['type'])->toContain('80');
});

it('os ecras de pacotes instalados ficam de fora por omissao', function (): void {
    expect(FontesAutomaticas::vemDeUmPacote(Filament\Resources\Resource::class))->toBeTrue()
        ->and(FontesAutomaticas::vemDeUmPacote(EncomendaResource::class))->toBeFalse();
});
