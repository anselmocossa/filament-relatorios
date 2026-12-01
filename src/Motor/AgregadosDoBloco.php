<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Filament\Relatorios\Motor\DTO\EscolhaDeMetrica;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;

final class AgregadosDoBloco
{
    /**
     * @return list<array{chave: string, rotulo: string, escolha: EscolhaDeMetrica}>
     */
    public static function de(?DefinicaoDeDominio $dominio, array $configuracao): array
    {
        $metricas = $dominio?->metricas() ?? [];
        $saida = [];

        foreach (array_slice($configuracao, 0, 10) as $item) {
            $coluna = $item['coluna'] ?? null;
            $funcao = $item['funcao'] ?? null;
            if (! is_string($coluna) || ! is_string($funcao) || ! isset($metricas[$coluna]) || ! $metricas[$coluna]->permite($funcao)) {
                continue;
            }

            $escolha = new EscolhaDeMetrica($coluna, $funcao, identificarPelaFuncao: true);
            $chave = $escolha->chaveDeSaida();
            $nome = MetricaDeRelatorio::ROTULOS[$funcao] ?? $funcao;

            $saida[$chave] = [
                'chave' => $chave,
                'rotulo' => $nome.' · '.$metricas[$coluna]->rotulo,
                'escolha' => $escolha,
            ];
        }

        return array_values($saida);
    }
}
