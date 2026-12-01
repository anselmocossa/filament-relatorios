<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor\DTO;

/** Uma metrica escolhida num bloco, com a conta pedida. */
final class EscolhaDeMetrica
{
    public function __construct(
        public readonly string $metrica,
        public readonly string $agregacao = MetricaDeRelatorio::SOMA,
        public readonly bool $identificarPelaFuncao = false,
    ) {}

    public function chaveDeSaida(): string
    {
        return $this->identificarPelaFuncao
            ? 'agregado_'.$this->metrica.'_'.$this->agregacao
            : $this->metrica;
    }
}
