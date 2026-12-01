<?php

declare(strict_types=1);

namespace Filament\Relatorios\Widgets;

use Filament\Relatorios\Servicos\DesenhadorDeBlocos;
use Filament\Relatorios\Widgets\Concerns\ConstroiBlocoDesenhavel;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use RuntimeException;

/**
 * O numero de um bloco: uma metrica agregada em grande. Mesmo contrato de
 * instanciacao do grafico e da tabela.
 */
class IndicadorDoRelatorio extends BaseWidget
{
    use ConstroiBlocoDesenhavel;

    protected static bool $isLazy = true;

    protected int|string|array $columnSpan = 1;

    /**
     * A grelha de DENTRO e sempre de uma coluna: um cartao so, que enche a
     * celula toda. Quem reparte a linha entre varios numeros e a grelha de
     * fora, nao esta.
     *
     * @var int | array<string, ?int> | null
     */
    protected int|array|null $columns = 1;

    protected function getStats(): array
    {
        $bloco = $this->blocoDesenhavel();

        if ($bloco === null) {
            return [Stat::make('Indicador', 'sem dados')];
        }

        try {
            $payload = app(DesenhadorDeBlocos::class)->numero($bloco);
        } catch (RuntimeException) {
            return [Stat::make('Indicador', 'sem dados')];
        }

        return [
            Stat::make($payload['label'], self::escrito($payload['value'])),
        ];
    }

    /** Numa escola a conta e quase sempre de pessoas: inteiro sem casas. */
    private static function escrito(float $valor): string
    {
        return floor($valor) === $valor
            ? number_format($valor, 0, ',', ' ')
            : number_format($valor, 2, ',', ' ');
    }
}
