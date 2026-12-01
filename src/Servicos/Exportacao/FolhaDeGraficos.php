<?php

declare(strict_types=1);

namespace Filament\Relatorios\Servicos\Exportacao;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;

/**
 * A folha "Gráficos": todos os gráficos do relatório juntos, como o PDF os
 * mostra, cada um nativo e ligado às células da folha de dados do seu bloco,
 * por isso mudar um valor lá muda o gráfico aqui. As folhas de dados ficam
 * limpas, só com a tabela.
 */
final class FolhaDeGraficos implements FromArray, WithCharts, WithTitle
{
    public const TITULO = 'Gráficos';

    /** Altura de cada gráfico na folha, em linhas (inclui uma de folga). */
    private const LINHAS_POR_GRAFICO = 22;

    /**
     * tipo PT → [plotType, direcção, grouping]
     *
     * @var array<string, array{0: string, 1: ?string, 2: ?string}>
     */
    private const TIPO_PLOT = [
        'coluna' => [DataSeries::TYPE_BARCHART, DataSeries::DIRECTION_COL, DataSeries::GROUPING_CLUSTERED],
        'barra' => [DataSeries::TYPE_BARCHART, DataSeries::DIRECTION_BAR, DataSeries::GROUPING_CLUSTERED],
        'linha' => [DataSeries::TYPE_LINECHART, DataSeries::DIRECTION_COL, DataSeries::GROUPING_STANDARD],
        'queijo' => [DataSeries::TYPE_PIECHART, null, DataSeries::GROUPING_STANDARD],
        'donut' => [DataSeries::TYPE_DONUTCHART, null, DataSeries::GROUPING_STANDARD],
    ];

    /**
     * @param  list<array{folha: string, titulo: string, tipo: string, linhas: int, series: int}>  $graficos
     *                                                                                                        a folha e o titulo da folha de dados do bloco; linhas e series descrevem-na
     */
    public function __construct(private readonly array $graficos) {}

    public function title(): string
    {
        return self::TITULO;
    }

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        return [['Os valores de cada gráfico estão na folha com o mesmo nome.']];
    }

    /**
     * @return list<Chart>
     */
    public function charts(): array
    {
        $charts = [];

        foreach (array_values($this->graficos) as $i => $grafico) {
            $topo = 3 + $i * self::LINHAS_POR_GRAFICO;
            $chart = self::construir($i, $grafico);
            $chart->setTopLeftPosition('A'.$topo);
            $chart->setBottomRightPosition('K'.($topo + self::LINHAS_POR_GRAFICO - 2));
            $charts[] = $chart;
        }

        return $charts;
    }

    /**
     * @param  array{folha: string, titulo: string, tipo: string, linhas: int, series: int}  $grafico
     */
    private static function construir(int $indice, array $grafico): Chart
    {
        $n = $grafico['linhas'];
        $folha = self::citarFolha($grafico['folha']);
        $ultimaLinha = $n + 1;

        $categorias = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $folha.'!$A$2:$A$'.$ultimaLinha, null, $n),
        ];

        $rotulos = [];
        $valores = [];

        for ($i = 0; $i < max($grafico['series'], 1); $i++) {
            $coluna = Coordinate::stringFromColumnIndex($i + 2);
            $rotulos[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $folha.'!$'.$coluna.'$1', null, 1);
            $valores[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $folha.'!$'.$coluna.'$2:$'.$coluna.'$'.$ultimaLinha, null, $n);
        }

        [$plotType, $direccao, $grouping] = self::TIPO_PLOT[$grafico['tipo']] ?? self::TIPO_PLOT['coluna'];

        $series = new DataSeries($plotType, $grouping, range(0, count($valores) - 1), $rotulos, $categorias, $valores, $direccao);

        $grupos = [$series];
        if ($grafico['tipo'] === 'misto' && count($valores) === 2) {
            $grupos = [
                new DataSeries($plotType, $grouping, [0], [$rotulos[0]], $categorias, [$valores[0]], $direccao),
                new DataSeries(DataSeries::TYPE_LINECHART, DataSeries::GROUPING_STANDARD, [1], [$rotulos[1]], $categorias, [$valores[1]]),
            ];
        }

        $legenda = count($valores) > 1 || in_array($grafico['tipo'], ['queijo', 'donut'], true)
            ? new Legend(Legend::POSITION_RIGHT, null, false)
            : null;

        return new Chart('grafico-'.($indice + 1), new Title($grafico['titulo']), $legenda, new PlotArea(null, $grupos));
    }

    private static function citarFolha(string $titulo): string
    {
        return "'".str_replace("'", "''", $titulo)."'";
    }
}
