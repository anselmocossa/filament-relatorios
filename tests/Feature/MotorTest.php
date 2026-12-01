<?php

declare(strict_types=1);

use Filament\Relatorios\Ligadores\Modulos;
use Filament\Relatorios\Motor\DTO\ColunaCalculada;
use Filament\Relatorios\Motor\DTO\EscolhaDeMetrica;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Motor\DTO\PedidoDeConsulta;
use Filament\Relatorios\Motor\Excepcoes\FormulaInsegura;
use Filament\Relatorios\Motor\MotorDeConsulta;
use Filament\Relatorios\Motor\RegistoDeDominios;
use Filament\Relatorios\Tests\Support\SoUmModulo;
use Filament\Relatorios\Tests\Support\Utilizador;
use Filament\Relatorios\Tests\Support\Venda;
use Filament\Relatorios\Tests\Support\VendasDominio;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    config()->set('relatorios.dominios', [VendasDominio::class]);
    app(RegistoDeDominios::class)->esquecer();

    foreach ([
        ['A', 'Baixa', 100, 2, '2026-11-03 10:00'],
        ['A', 'Baixa', 50, 1, '2026-11-20 10:00'],
        ['A', 'Matola', 70, 4, '2026-12-01 09:00'],
        ['B', 'Baixa', 999, 9, '2026-11-05 10:00'],
    ] as [$empresa, $loja, $valor, $quantidade, $quando]) {
        Venda::query()->create(['tenant_id' => $empresa, 'loja' => $loja, 'valor' => $valor, 'quantidade' => $quantidade, 'vendida_em' => $quando]);
    }
});

it('agrupa por mes e soma, so na empresa dada', function (): void {
    $linhas = app(MotorDeConsulta::class)->correr(new VendasDominio, 'A', new PedidoDeConsulta(
        dimensao: 'mes',
        metricas: [new EscolhaDeMetrica('valor', MetricaDeRelatorio::SOMA)],
    ));

    $porMes = collect($linhas)->mapWithKeys(fn (array $l): array => [substr((string) $l['dimensao'], 0, 7) => (float) $l['valor']]);

    expect($porMes->all())->toBe(['2026-11' => 150.0, '2026-12' => 70.0]);
});

it('a coluna calculada corre a formula segura e recusa a que nao e', function (): void {
    $motor = app(MotorDeConsulta::class);

    $linhas = $motor->correr(new VendasDominio, 'A', new PedidoDeConsulta(
        dimensao: 'loja',
        metricas: [
            new EscolhaDeMetrica('valor', MetricaDeRelatorio::SOMA),
            new EscolhaDeMetrica('quantidade', MetricaDeRelatorio::SOMA),
        ],
        colunasCalculadas: [new ColunaCalculada('preco_medio', 'Preco medio', 'round(valor / quantidade, 2)')],
    ));

    $baixa = collect($linhas)->firstWhere('dimensao', 'Baixa');
    expect((float) $baixa['preco_medio'])->toBe(50.0);

    expect(fn () => $motor->correr(new VendasDominio, 'A', new PedidoDeConsulta(
        dimensao: 'loja',
        metricas: [new EscolhaDeMetrica('valor', MetricaDeRelatorio::SOMA)],
        colunasCalculadas: [new ColunaCalculada('x', 'X', 'valor; system("ls")')],
    )))->toThrow(FormulaInsegura::class);
});

it('sem RegraDeAprovacao ligada a medida Aprovacao nao se oferece', function (): void {
    $quantidade = (new VendasDominio)->metricas()['quantidade'];

    expect($quantidade->opcoesDeAgregacao())->not->toHaveKey(MetricaDeRelatorio::APROVACAO)
        ->and($quantidade->permite(MetricaDeRelatorio::APROVACAO))->toBeFalse()
        ->and($quantidade->permite(MetricaDeRelatorio::SOMA))->toBeTrue();
});

it('a fonte de um modulo desligado nao aparece em disponiveis()', function (): void {
    Permission::findOrCreate('ViewAny:Venda');
    $quem = Utilizador::query()->create(['name' => 'Ana']);
    $quem->givePermissionTo('ViewAny:Venda');

    expect(app(RegistoDeDominios::class)->disponiveis($quem)->map->chave()->all())->toBe(['vendas']);

    config()->set('relatorios.ligadores.Modulos', SoUmModulo::class);
    app()->forgetInstance(Modulos::class);
    expect(app(RegistoDeDominios::class)->disponiveis($quem))->toHaveCount(1);

    app()->instance(Modulos::class, new class implements Modulos
    {
        public function activo(UnitEnum|string|null $modulo): bool
        {
            return false;
        }
    });

    expect(app(RegistoDeDominios::class)->disponiveis($quem))->toBeEmpty();
});
