<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Carbon\CarbonImmutable;
use Filament\Relatorios\Ligadores\Periodos;
use Filament\Relatorios\Motor\Excepcoes\ConsultaInvalida;

/**
 * Resolve o periodo escolhido num intervalo [inicio, fim], sempre em UTC, que
 * e o fuso de armazenamento. Mostrar em hora de Maputo e de quem mostra o
 * resultado, nunca do motor.
 *
 * Alem dos periodos do store, esta casa tem o ano lectivo: numa escola o que
 * interessa quase sempre e "este ano lectivo", nao "este ano civil".
 */
final class ResolucaoDePeriodos
{
    public const HOJE = 'hoje';

    public const ONTEM = 'ontem';

    public const SETE_DIAS = '7dias';

    public const MES_CORRENTE = 'mes_corrente';

    public const MES_ANTERIOR = 'mes_anterior';

    public const TRIMESTRE_CORRENTE = 'trimestre_corrente';

    public const ANO_CORRENTE = 'ano_corrente';

    public const INTERVALO_FIXO = 'intervalo_fixo';

    public const PERGUNTAR = 'perguntar';

    /** @var list<string> */
    public const TODOS = [
        self::HOJE,
        self::ONTEM,
        self::SETE_DIAS,
        self::MES_CORRENTE,
        self::MES_ANTERIOR,
        self::TRIMESTRE_CORRENTE,
        self::ANO_CORRENTE,
        self::INTERVALO_FIXO,
        self::PERGUNTAR,
    ];

    /** @var array<string, string> */
    public const ROTULOS = [
        self::HOJE => 'Hoje',
        self::ONTEM => 'Ontem',
        self::SETE_DIAS => 'Últimos 7 dias',
        self::MES_CORRENTE => 'Mês corrente',
        self::MES_ANTERIOR => 'Mês anterior',
        self::TRIMESTRE_CORRENTE => 'Trimestre corrente',
        self::ANO_CORRENTE => 'Ano corrente',
        self::INTERVALO_FIXO => 'Intervalo fixo',
        self::PERGUNTAR => 'Perguntar ao executar',
    ];

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null null quando o
     *                                                            periodo e "perguntar" e ainda nao tem intervalo: quem chama pede-o.
     */
    public function resolver(string $periodo, ?string $de = null, ?string $ate = null): ?array
    {
        $agora = CarbonImmutable::now('UTC');

        return match ($periodo) {
            self::HOJE => [$agora->startOfDay(), $agora->endOfDay()],
            self::ONTEM => [$agora->subDay()->startOfDay(), $agora->subDay()->endOfDay()],
            self::SETE_DIAS => [$agora->subDays(6)->startOfDay(), $agora->endOfDay()],
            self::MES_CORRENTE => [$agora->startOfMonth(), $agora->endOfMonth()],
            self::MES_ANTERIOR => [$agora->subMonthNoOverflow()->startOfMonth(), $agora->subMonthNoOverflow()->endOfMonth()],
            self::TRIMESTRE_CORRENTE => [$agora->startOfQuarter(), $agora->endOfQuarter()],
            self::ANO_CORRENTE => [$agora->startOfYear(), $agora->endOfYear()],
            self::INTERVALO_FIXO, self::PERGUNTAR => $this->intervaloDado($de, $ate),
            default => app(Periodos::class)->resolver($periodo, $agora) ?? throw ConsultaInvalida::periodoDesconhecido($periodo),
        };
    }

    /**
     * Os periodos do plugin com os do projecto antes do intervalo fixo, pela
     * ordem em que aparecem no assistente.
     *
     * @return array<string, string>
     */
    public static function opcoes(): array
    {
        $fixos = array_diff_key(self::ROTULOS, [self::INTERVALO_FIXO => true, self::PERGUNTAR => true]);

        return $fixos + app(Periodos::class)->opcoes() + [
            self::INTERVALO_FIXO => self::ROTULOS[self::INTERVALO_FIXO],
            self::PERGUNTAR => self::ROTULOS[self::PERGUNTAR],
        ];
    }

    /** O periodo de um relatorio novo: o do projecto, ou o ano corrente. */
    public static function omissao(): string
    {
        return app(Periodos::class)->omissao() ?? self::ANO_CORRENTE;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    private function intervaloDado(?string $de, ?string $ate): ?array
    {
        if ($de === null || $ate === null) {
            return null;
        }

        return [
            CarbonImmutable::parse($de, 'UTC')->startOfDay(),
            CarbonImmutable::parse($ate, 'UTC')->endOfDay(),
        ];
    }
}
