<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Concerns;

/**
 * A regra da grelha dos blocos, partilhada pela pagina do relatorio e pela
 * pre-visualizacao do assistente: as duas precisam da MESMA decisao de
 * largura por bloco.
 *
 * Uma tabela espremida em meia coluna ao lado de um grafico nao se le: por
 * isso um bloco de largura total ocupa a linha inteira. Os numeros saem da
 * ordem geral e sobem para uma grelha propria no topo, ate quatro por linha,
 * porque espalhados pelo meio dos outros deixavam buracos. Um texto tambem
 * e largura total: a altura irregular dele deixava buraco morto ao lado de um
 * grafico alto.
 */
trait CalculaGrelhaDeBlocos
{
    /**
     * Um bloco de largura total (tabela ou texto) e sempre linha inteira e
     * quebra o grupo a volta dele. Os outros formam grupos de blocos
     * seguidos e repartem a linha aos pares; se o grupo tiver um numero
     * impar, o ULTIMO leva a linha inteira sozinho, para nunca ficar meio
     * vazio ao lado de nada.
     *
     * @param  list<bool>  $larguraTotal  pela ordem gravada
     * @return list<int> 2 = linha inteira, 1 = metade
     */
    protected static function largurasDosBlocos(array $larguraTotal): array
    {
        $larguras = array_fill(0, count($larguraTotal), 1);
        $inicioDoGrupo = null;

        $fecharGrupo = function (int $fim) use (&$larguras, &$inicioDoGrupo): void {
            if ($inicioDoGrupo === null) {
                return;
            }

            if (($fim - $inicioDoGrupo) % 2 === 1) {
                $larguras[$fim - 1] = 2;
            }

            $inicioDoGrupo = null;
        };

        foreach ($larguraTotal as $indice => $eLarguraTotal) {
            if ($eLarguraTotal) {
                $fecharGrupo($indice);
                $larguras[$indice] = 2;

                continue;
            }

            $inicioDoGrupo ??= $indice;
        }

        $fecharGrupo(count($larguraTotal));

        return $larguras;
    }

    /**
     * O plano de disposicao de um relatorio com varios blocos. Os indices sao
     * as POSICOES ORIGINAIS, pela ordem gravada.
     *
     * `colunasDosNumeros` e o minimo entre quantos numeros ha e quatro: um a
     * tres numeros repartem a linha por igual, quatro enchem-na, e cinco ou
     * mais seguem em linhas de quatro.
     *
     * @param  list<bool>  $eNumero  pela ordem gravada
     * @param  list<bool>  $eLarguraTotal  pela ordem gravada
     * @return array{numerosOrdem: list<int>, colunasDosNumeros: int, restoOrdem: list<int>, restoLarguras: array<int, int>}
     */
    protected static function disposicaoDosBlocos(array $eNumero, array $eLarguraTotal): array
    {
        $numerosOrdem = [];
        $restoOrdem = [];

        foreach ($eNumero as $indice => $numero) {
            if ($numero) {
                $numerosOrdem[] = $indice;
            } else {
                $restoOrdem[] = $indice;
            }
        }

        $restoLarguraTotal = array_map(fn (int $indice): bool => $eLarguraTotal[$indice], $restoOrdem);
        $sequenciais = static::largurasDosBlocos($restoLarguraTotal);

        $restoLarguras = [];

        foreach ($restoOrdem as $posicao => $indice) {
            $restoLarguras[$indice] = $sequenciais[$posicao];
        }

        return [
            'numerosOrdem' => $numerosOrdem,
            'colunasDosNumeros' => $numerosOrdem === [] ? 0 : min(count($numerosOrdem), 4),
            'restoOrdem' => $restoOrdem,
            'restoLarguras' => $restoLarguras,
        ];
    }
}
