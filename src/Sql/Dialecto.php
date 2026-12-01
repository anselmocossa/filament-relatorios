<?php

declare(strict_types=1);

namespace Filament\Relatorios\Sql;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Os bocados de SQL que mudam de base para base. As fontes escrevem as
 * expressoes das dimensoes por aqui, e o mesmo relatorio corre em Postgres e
 * em SQL Server. A coluna vem sempre da propria fonte, nunca de quem usa.
 */
final class Dialecto
{
    private const UNIDADES = ['day', 'week', 'month', 'year'];

    /** O driver da ligacao (pgsql, sqlsrv...); null para a ligacao por omissao. */
    public static function driver(?string $ligacao = null): string
    {
        return DB::connection($ligacao)->getDriverName();
    }

    /**
     * O inicio do dia, da semana (segunda-feira), do mes ou do ano de uma
     * coluna de data.
     */
    public static function truncarData(string $unidade, string $coluna, ?string $driver = null): string
    {
        if (! in_array($unidade, self::UNIDADES, true)) {
            throw new InvalidArgumentException("Unidade de data desconhecida: {$unidade}.");
        }

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $coluna) !== 1) {
            throw new InvalidArgumentException("Coluna invalida: {$coluna}.");
        }

        $driver ??= self::driver();

        if ($driver === 'sqlite') {
            // SQLite nao tem DATE_TRUNC. A semana: recua seis dias e avanca
            // ate a segunda-feira seguinte (ou a propria, se ja for segunda).
            return match ($unidade) {
                'day' => "date({$coluna})",
                'week' => "date({$coluna}, '-6 days', 'weekday 1')",
                'month' => "date({$coluna}, 'start of month')",
                'year' => "date({$coluna}, 'start of year')",
            };
        }

        if ($driver !== 'sqlsrv') {
            return "DATE_TRUNC('{$unidade}', {$coluna})";
        }

        // SQL Server: so o DATETRUNC do 2022 corta a data. Estas formas correm
        // em qualquer versao e a semana comeca a segunda, como no Postgres,
        // seja qual for o SET DATEFIRST da ligacao.
        return match ($unidade) {
            'day' => "CAST({$coluna} AS date)",
            'week' => "DATEADD(day, -((DATEPART(weekday, {$coluna}) + @@DATEFIRST - 2) % 7), CAST({$coluna} AS date))",
            'month' => "DATEFROMPARTS(YEAR({$coluna}), MONTH({$coluna}), 1)",
            'year' => "DATEFROMPARTS(YEAR({$coluna}), 1, 1)",
        };
    }
}
