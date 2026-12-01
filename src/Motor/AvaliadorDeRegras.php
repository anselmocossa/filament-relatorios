<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Filament\QueryBuilder\Forms\Components\RuleBuilder;

/**
 * Aplica as regras do construtor de filtros (o mesmo JSON que o Filament
 * grava) a linhas ja montadas em PHP. Notas nao e uma consulta SQL, por
 * isso o scope do Eloquent nao chega.
 *
 * As regras do topo juntam-se com E. Um bloco "ou" junta os grupos com OU.
 * Um operador desconhecido corta a linha. Uma regra sem o valor ainda por
 * preencher nao corta.
 */
final class AvaliadorDeRegras
{
    /**
     * @param  list<array<string, mixed>>  $linhas
     * @param  list<array<string, mixed>>  $regras
     * @return list<array<string, mixed>>
     */
    public function passam(array $linhas, array $regras): array
    {
        if ($regras === []) {
            return $linhas;
        }

        return array_values(array_filter(
            $linhas,
            fn (array $linha): bool => $this->cumpre($linha, $regras),
        ));
    }

    /**
     * @param  array<string, mixed>  $linha
     * @param  list<array<string, mixed>>  $regras
     */
    private function cumpre(array $linha, array $regras): bool
    {
        foreach ($regras as $regra) {
            if (! is_array($regra)) {
                continue;
            }

            if (($regra['type'] ?? null) === RuleBuilder::OR_BLOCK_NAME) {
                $grupos = $regra['data'][RuleBuilder::OR_BLOCK_GROUPS_REPEATER_NAME] ?? [];

                if (! $this->cumpreOu($linha, is_array($grupos) ? $grupos : [])) {
                    return false;
                }

                continue;
            }

            if (! $this->cumpreRegra($linha, $regra)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $linha
     * @param  list<mixed>  $grupos
     */
    private function cumpreOu(array $linha, array $grupos): bool
    {
        if ($grupos === []) {
            return true;
        }

        foreach ($grupos as $grupo) {
            $regras = is_array($grupo) ? ($grupo['rules'] ?? []) : [];

            if (is_array($regras) && $this->cumpre($linha, $regras)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $linha
     * @param  array<string, mixed>  $regra
     */
    private function cumpreRegra(array $linha, array $regra): bool
    {
        $tipo = $regra['type'] ?? null;
        $data = $regra['data'] ?? null;

        if (! is_string($tipo) || $tipo === '' || ! is_array($data)) {
            return true;
        }

        $operador = (string) ($data['operator'] ?? '');
        $inverso = str_ends_with($operador, '.inverse');
        $nome = $inverso ? substr($operador, 0, -strlen('.inverse')) : $operador;
        $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
        $resultado = $this->operador($nome, $linha[$tipo] ?? null, $settings);

        if ($resultado === null) {
            return true;
        }

        return $inverso ? ! $resultado : $resultado;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function operador(string $nome, mixed $valor, array $settings): ?bool
    {
        if ($nome === 'isFilled') {
            return filled($valor) && (string) $valor !== '';
        }

        if ($nome === 'equals' && array_key_exists('number', $settings)) {
            return $this->comparaNumero($nome, $valor, $settings['number']);
        }

        if (in_array($nome, ['equals', 'contains', 'startsWith', 'endsWith'], true)) {
            $texto = $settings['text'] ?? null;

            if (! is_string($texto) || $texto === '') {
                return null;
            }

            $haystack = mb_strtolower((string) $valor);
            $needle = mb_strtolower($texto);

            return match ($nome) {
                'equals' => $haystack === $needle,
                'contains' => str_contains($haystack, $needle),
                'startsWith' => str_starts_with($haystack, $needle),
                'endsWith' => str_ends_with($haystack, $needle),
            };
        }

        if (in_array($nome, ['isMin', 'isMax'], true)) {
            return $this->comparaNumero($nome, $valor, $settings['number'] ?? null);
        }

        return false;
    }

    private function comparaNumero(string $nome, mixed $valor, mixed $numero): ?bool
    {
        if (! is_numeric($numero)) {
            return null;
        }

        if (! is_numeric($valor)) {
            return false;
        }

        return match ($nome) {
            'equals' => (float) $valor === (float) $numero,
            'isMin' => (float) $valor >= (float) $numero,
            'isMax' => (float) $valor <= (float) $numero,
            default => false,
        };
    }
}
