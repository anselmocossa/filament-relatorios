<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Filament\Relatorios\Motor\Excepcoes\FormulaInsegura;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\ExpressionLanguage\SyntaxError;

/**
 * Avaliador seguro das formulas das colunas calculadas: a linguagem de
 * expressoes do Symfony, nunca eval, nunca SQL cru.
 *
 * O mesmo motor serve os dois usos: coluna calculada (linha a linha, antes de
 * agregar) e medida (uma vez por linha ja agregada, o que evita a media de
 * medias, ja que SUM(a-b) = SUM(a)-SUM(b) mas AVG(a)/AVG(b) nao e AVG(a/b)).
 *
 * Duas camadas: validar() so aceita os nomes da lista branca do dominio, e
 * corre ANTES de qualquer consulta; avaliar() so conhece quatro funcoes, por
 * isso um ';' ou uma subconsulta nem chegam a parsear.
 */
final class AvaliadorDeFormulas
{
    private readonly ExpressionLanguage $linguagem;

    public function __construct()
    {
        $this->linguagem = new ExpressionLanguage;
        $this->registarFuncoes();
    }

    /**
     * @param  list<string>  $nomesPermitidos
     *
     * @throws FormulaInsegura
     */
    public function validar(string $formula, array $nomesPermitidos): void
    {
        try {
            $this->linguagem->parse($formula, array_values($nomesPermitidos));
        } catch (SyntaxError $e) {
            throw new FormulaInsegura("Fórmula inválida: {$e->getMessage()}");
        }
    }

    /**
     * Os nomes permitidos sao exactamente as chaves dos valores dados: uma
     * formula que peca um campo ausente desta linha falha aqui, alto e a
     * tempo, em vez de valer zero em silencio.
     *
     * @param  array<string, mixed>  $valores
     *
     * @throws FormulaInsegura
     */
    public function avaliar(string $formula, array $valores): float
    {
        $this->validar($formula, array_keys($valores));

        $seguros = array_map(
            static fn (mixed $valor): float => is_numeric($valor) ? (float) $valor : 0.0,
            $valores,
        );

        $resultado = $this->linguagem->evaluate($formula, $seguros);

        if (! is_int($resultado) && ! is_float($resultado)) {
            throw new FormulaInsegura('A fórmula não devolveu um número.');
        }

        return (float) $resultado;
    }

    /** So arredondar, modulo, minimo e maximo: registadas a mao para o conjunto ser exactamente este. */
    private function registarFuncoes(): void
    {
        $this->linguagem->register(
            'round',
            static fn (string $num, string $casas = '0'): string => sprintf('round(%s, %s)', $num, $casas),
            static fn (array $valores, float $num, int $casas = 0): float => round($num, $casas),
        );

        $this->linguagem->register(
            'abs',
            static fn (string $num): string => sprintf('abs(%s)', $num),
            static fn (array $valores, float $num): float => abs($num),
        );

        $this->linguagem->register(
            'min',
            static fn (string ...$args): string => sprintf('min(%s)', implode(', ', $args)),
            static fn (array $valores, float ...$args): float => min($args),
        );

        $this->linguagem->register(
            'max',
            static fn (string ...$args): string => sprintf('max(%s)', implode(', ', $args)),
            static fn (array $valores, float ...$args): float => max($args),
        );
    }
}
