<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Filament\Relatorios\Motor\Excepcoes\FormulaInsegura;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\ExpressionLanguage\ParsedExpression;
use Symfony\Component\ExpressionLanguage\SyntaxError;

final class ColunasPorLinha
{
    private readonly ExpressionLanguage $linguagem;

    public function __construct()
    {
        $this->linguagem = new ExpressionLanguage;
    }

    /** @return array{campos: array<string, string>, expressao: ParsedExpression} */
    public function preparar(DefinicaoDeDominio $dominio, array $config): array
    {
        $modo = $config['modo'] ?? 'regra';
        $campos = [];
        $nomes = [];

        foreach ($dominio->colunasDoDetalhe() as $chave => $nome) {
            $alias = 'campo_'.count($campos);
            $campos[$chave] = $alias;
            $nomes[$chave] = $alias;
            $nomes[$dominio->chave().'.'.$chave] = $alias;
            $nomes[mb_strtolower($nome)] ??= $alias;
        }

        if ($modo === 'regra') {
            $campo = $config['campo'] ?? '';
            if (! is_string($campo) || ! isset($campos[$campo])) {
                throw new FormulaInsegura('Escolhe um campo para a regra.');
            }

            $codigo = '('.$campos[$campo].' == '.$this->texto((string) ($config['comparar'] ?? '')).') ? '
                .$this->texto((string) ($config['se_sim'] ?? '')).' : '.$this->texto((string) ($config['se_nao'] ?? ''));
        } elseif (in_array($modo, ['formula', 'sql'], true)) {
            $entrada = trim((string) ($config['expressao'] ?? ''));
            if ($entrada === '' || strlen($entrada) > 2000) {
                throw new FormulaInsegura('Indica uma expressão até 2000 caracteres.');
            }

            $tokens = $this->tokens($entrada, $nomes);
            $partes = array_column($tokens, 'valor');
            if (($partes[0] ?? null) === 'CASE') {
                if ($modo !== 'sql') {
                    throw new FormulaInsegura('Usa o modo Expressão SQL para um CASE.');
                }
                $codigo = $this->caso($partes);
            } else {
                $codigo = implode(' ', $partes);
            }

            $usados = array_column($tokens, 'campo');
            $campos = array_filter($campos, fn (string $alias): bool => in_array($alias, $usados, true));
            if ($campos === []) {
                throw new FormulaInsegura('Insere pelo menos um campo da tabela.');
            }
        } else {
            throw new FormulaInsegura('Escolhe um modo válido para a coluna.');
        }

        try {
            return ['campos' => $campos, 'expressao' => $this->linguagem->parse($codigo, array_values($campos))];
        } catch (SyntaxError) {
            throw new FormulaInsegura('Revê os parênteses e a sintaxe da expressão.');
        }
    }

    public function calcular(array $preparada, array $linha): mixed
    {
        $valores = [];

        foreach ($preparada['campos'] as $chave => $alias) {
            $valores[$alias] = $linha[$chave] ?? null;
        }

        try {
            return $this->linguagem->evaluate($preparada['expressao'], $valores);
        } catch (\ArithmeticError|\TypeError) {
            return null;
        }
    }

    private function tokens(string $entrada, array $nomes): array
    {
        $padrao = <<<'REGEX'
~\G\s*(\[[^\[\]]+\]|'(?:[^']|'')*'|<=|>=|<>|[=<>+*/()-]|\d+(?:[.,]\d+)?|[a-z_][a-z0-9_.]*)~i
REGEX;
        $tokens = [];
        $palavras = ['case', 'when', 'then', 'else', 'end'];

        for ($posicao = 0; $posicao < strlen($entrada); $posicao += strlen($troco[0])) {
            if (count($tokens) >= 160 || ! preg_match($padrao, $entrada, $troco, offset: $posicao)) {
                throw new FormulaInsegura('A expressão contém um elemento inválido.');
            }

            $token = $troco[1];
            $chave = mb_strtolower(trim($token, '[]'));
            $campo = ! str_starts_with($token, "'") ? ($nomes[$chave] ?? null) : null;
            $valor = match (true) {
                $campo !== null => $campo,
                in_array($chave, $palavras, true) => strtoupper($chave),
                str_starts_with($token, "'") => $this->texto(str_replace("''", "'", substr($token, 1, -1))),
                $token === '=' => '==',
                $token === '<>' => '!=',
                is_numeric(str_replace(',', '.', $token)) => str_replace(',', '.', $token),
                in_array($chave, ['and', 'or', 'not', 'true', 'false', 'null', '+', '-', '*', '/', '(', ')', '<', '>', '<=', '>='], true) => $chave,
                default => throw new FormulaInsegura('Campo ou operador desconhecido: '.$token.'.'),
            };

            $tokens[] = ['valor' => $valor, 'campo' => $campo];
        }

        return $tokens;
    }

    private function caso(array $tokens): string
    {
        $partes = implode(' ', array_map(
            fn (string $token): string => in_array($token, ['CASE', 'WHEN', 'THEN', 'ELSE', 'END'], true) ? "\x1f{$token}\x1f" : $token,
            $tokens,
        ));
        $partes = array_map('trim', preg_split('/\x1f/', $partes, flags: PREG_SPLIT_NO_EMPTY));
        $partes = array_values(array_filter($partes, fn (string $token): bool => $token !== ''));

        $ramificacoes = [];
        $i = 1;
        while (($partes[$i] ?? null) === 'WHEN' && ($partes[$i + 2] ?? null) === 'THEN' && isset($partes[$i + 3])) {
            $ramificacoes[] = [$partes[$i + 1], $partes[$i + 3]];
            $i += 4;
        }

        if ($ramificacoes === [] || ($partes[$i] ?? null) !== 'ELSE' || ($partes[$i + 2] ?? null) !== 'END' || count($partes) !== $i + 3) {
            throw new FormulaInsegura('Cada WHEN precisa de THEN. Termina a expressão com ELSE e END.');
        }

        $codigo = $partes[$i + 1];
        foreach (array_reverse($ramificacoes) as [$condicao, $saida]) {
            $codigo = '('.$condicao.') ? ('.$saida.') : ('.$codigo.')';
        }

        return $codigo;
    }

    private function texto(string $texto): string
    {
        return json_encode($texto, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
