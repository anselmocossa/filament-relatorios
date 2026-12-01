<?php

declare(strict_types=1);

namespace Filament\Relatorios\Motor;

use Filament\Relatorios\Motor\DTO\EscolhaDeMetrica;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Motor\Excepcoes\ConsultaInvalida;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\ExpressionLanguage\ParsedExpression;
use Symfony\Component\ExpressionLanguage\SyntaxError;

final class ConsultaDoGrafico
{
    public const CONTAGEM = 'contagem_de_registos';

    /**
     * A consulta do editor traduz-se em escolhas do motor. O texto introduzido
     * nunca e executado pela base de dados.
     *
     * @return array{dimensao: string, escolhas: list<EscolhaDeMetrica>, rotulos: list<string>, declaradas: array<string, MetricaDeRelatorio>, predicado: ?ParsedExpression, campos: list<string>}
     */
    public function ler(string $texto, DefinicaoDeDominio $dominio): array
    {
        $identificador = '[a-z_][a-z0-9_]*';
        $padrao = '/\ASELECT\s+('.$identificador.')\s*,\s*(.+?)\s+FROM\s+('.$identificador.')(?:\s+WHERE\s+(.+?))?\s+GROUP\s+BY\s+('.$identificador.')\s*;?\z/is';

        if (strlen($texto) > 4000 || ! preg_match($padrao, trim($texto), $partes)) {
            throw new ConsultaInvalida('Usa SELECT com uma categoria, FROM e GROUP BY. WHERE é opcional.');
        }

        [, $categoria, $medidas, $fonte, $where, $grupo] = $partes;
        $dimensao = strtolower($categoria);
        if (! ($dominio instanceof FonteDeLinhas) || strtolower($fonte) !== $dominio->chave()) {
            throw new ConsultaInvalida('Usa o identificador da fonte seleccionada no gráfico.');
        }
        if ($dimensao !== strtolower($grupo) || ! isset($dominio->dimensoes()[$dimensao])) {
            throw new ConsultaInvalida('A primeira coluna do SELECT deve ser uma categoria disponível e igual ao GROUP BY.');
        }

        $alias = '(?:'.$identificador.'|"(?:[^"]|"")+")';
        $medida = '(COUNT|AVG|SUM)\s*\(\s*(\*|'.$identificador.')\s*\)(?:\s+AS\s+('.$alias.'))?';
        if (! preg_match('/\A'.$medida.'(?:\s*,\s*'.$medida.')?\z/i', $medidas, $series)) {
            throw new ConsultaInvalida('Escolhe uma ou duas medidas COUNT(*), AVG ou SUM.');
        }

        $escolhas = [];
        $rotulos = [];
        $metricas = [self::CONTAGEM => new MetricaDeRelatorio(self::CONTAGEM, 'Contagem de registos', '*', [MetricaDeRelatorio::CONTAR])];

        foreach ($dominio->metricas() as $chave => $campoNumerico) {
            if ($campoNumerico->coluna === $chave && ($campoNumerico->permite(MetricaDeRelatorio::MEDIA) || $campoNumerico->permite(MetricaDeRelatorio::SOMA))) {
                $metricas[$chave] = new MetricaDeRelatorio($chave, $campoNumerico->rotulo, $chave, [MetricaDeRelatorio::MEDIA, MetricaDeRelatorio::SOMA]);
            }
        }

        foreach (array_chunk(array_slice($series, 1), 3) as $serie) {
            [$operacao, $campo] = $serie;
            $conta = match (strtoupper($operacao)) {
                'AVG' => MetricaDeRelatorio::MEDIA,
                'SUM' => MetricaDeRelatorio::SOMA,
                default => MetricaDeRelatorio::CONTAR,
            };
            $chave = $campo === '*' ? self::CONTAGEM : strtolower($campo);
            $metrica = $metricas[$chave] ?? null;
            if (($conta === MetricaDeRelatorio::CONTAR) !== ($campo === '*') || ! $metrica?->permite($conta)) {
                throw new ConsultaInvalida('A medida deve usar COUNT(*) ou um campo numérico compatível com AVG ou SUM.');
            }

            $escolha = new EscolhaDeMetrica($chave, $conta, identificarPelaFuncao: true);
            $saida = $escolha->chaveDeSaida();
            if (isset($escolhas[$saida])) {
                throw new ConsultaInvalida('Escolhe duas medidas diferentes.');
            }

            $escolhas[$saida] = $escolha;
            $nome = $serie[2] ?? '';
            $rotulos[] = $nome === ''
                ? ($campo === '*' ? $metrica->rotulo : MetricaDeRelatorio::ROTULOS[$conta].' · '.$metrica->rotulo)
                : str_replace('""', '"', trim($nome, '"'));
        }

        $campos = array_keys($dominio->dimensoes() + $dominio->colunasDoDetalhe());
        $predicado = trim($where) === '' ? null : $this->compilarCondicao($where, $campos);

        return ['dimensao' => $dimensao, 'escolhas' => array_values($escolhas), 'rotulos' => $rotulos, 'declaradas' => $metricas, 'predicado' => $predicado, 'campos' => $campos];
    }

    /** @return list<array<string, mixed>> */
    public function filtrar(array $linhas, ?ParsedExpression $predicado, array $campos): array
    {
        if ($predicado === null) {
            return $linhas;
        }

        $linguagem = new ExpressionLanguage;
        $predefinidos = array_fill_keys($campos, null);

        return array_values(array_filter($linhas, static function (array $linha) use ($predicado, $linguagem, $predefinidos): bool {
            try {
                return $linguagem->evaluate($predicado, array_replace($predefinidos, array_intersect_key($linha, $predefinidos))) === true;
            } catch (\ArithmeticError|\TypeError) {
                return false;
            }
        }));
    }

    private function compilarCondicao(string $texto, array $campos): ParsedExpression
    {
        $padrao = <<<'REGEX'
~\G\s*('(?:[^']|'')*'|<=|>=|<>|[=<>+*/()-]|\d+(?:\.\d+)?|[a-z_][a-z0-9_]*)~i
REGEX;
        $tokens = [];
        $texto = trim($texto);

        for ($posicao = 0; $posicao < strlen($texto); $posicao += strlen($trecho[0])) {
            if (count($tokens) >= 160 || ! preg_match($padrao, $texto, $trecho, offset: $posicao)) {
                throw new ConsultaInvalida('A condição WHERE contém um elemento inválido.');
            }

            $token = $trecho[1];
            $chave = strtolower($token);
            if (str_starts_with($token, "'")) {
                $tokens[] = json_encode(str_replace("''", "'", substr($token, 1, -1)), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } elseif (in_array($chave, $campos, true)) {
                if (preg_match('/\G\s*\(/', $texto, offset: $posicao + strlen($trecho[0]))) {
                    throw new ConsultaInvalida('Funções são aceites na lista de medidas.');
                }

                $tokens[] = $chave;
            } elseif (is_numeric($chave) || in_array($chave, ['and', 'or', 'not', 'true', 'false', 'null', '<', '>', '<=', '>=', '+', '-', '*', '/', '(', ')'], true)) {
                $tokens[] = $chave;
            } elseif ($chave === '=' || $chave === '<>') {
                $tokens[] = $chave === '=' ? '==' : '!=';
            } else {
                throw new ConsultaInvalida("Campo desconhecido na condição WHERE: {$token}.");
            }
        }

        try {
            return (new ExpressionLanguage)->parse(implode(' ', $tokens), $campos);
        } catch (SyntaxError) {
            throw new ConsultaInvalida('Revê os operadores e parênteses da cláusula WHERE.');
        }
    }
}
