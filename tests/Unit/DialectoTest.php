<?php

declare(strict_types=1);

use Filament\Relatorios\Sql\Dialecto;

it('em Postgres trunca a data com DATE_TRUNC', function (): void {
    expect(Dialecto::truncarData('month', 'created_at', 'pgsql'))->toBe("DATE_TRUNC('month', created_at)")
        ->and(Dialecto::truncarData('year', 'm.data', 'pgsql'))->toBe("DATE_TRUNC('year', m.data)");
});

it('em SQL Server trunca o dia, a semana, o mes e o ano sem DATETRUNC', function (): void {
    expect(Dialecto::truncarData('day', 'created_at', 'sqlsrv'))->toBe('CAST(created_at AS date)')
        ->and(Dialecto::truncarData('month', 'created_at', 'sqlsrv'))->toBe('DATEFROMPARTS(YEAR(created_at), MONTH(created_at), 1)')
        ->and(Dialecto::truncarData('year', 'created_at', 'sqlsrv'))->toBe('DATEFROMPARTS(YEAR(created_at), 1, 1)')
        ->and(Dialecto::truncarData('week', 'created_at', 'sqlsrv'))->toContain('@@DATEFIRST');
});

it('recusa unidades e colunas que nao sejam identificadores', function (string $unidade, string $coluna): void {
    expect(fn () => Dialecto::truncarData($unidade, $coluna, 'pgsql'))->toThrow(InvalidArgumentException::class);
})->with([
    ['hour', 'created_at'],
    ['month', 'created_at); drop table x; --'],
    ['month', "'2026-01-01'"],
]);

it('na ligacao actual (Postgres) a expressao corre e da o primeiro dia do mes', function (): void {
    DB::statement('create temporary table datas_teste (d timestamp)');
    DB::table('datas_teste')->insert(['d' => '2026-12-17 15:30:00']);

    $linha = DB::selectOne('select '.Dialecto::truncarData('month', 'd').' as m from datas_teste');

    expect(substr((string) $linha->m, 0, 10))->toBe('2026-12-01');
});
