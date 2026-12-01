<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages\Relatorios\Ver\Apoio;

use Carbon\CarbonImmutable;
use Filament\QueryBuilder\Models\Scopes\QueryBuilderScope;
use Filament\Relatorios\Models\BlocoDeRelatorio;
use Filament\Relatorios\Motor\DefinicaoDeDominio;
use Filament\Relatorios\Motor\DTO\DimensaoDeRelatorio;
use Filament\Relatorios\Motor\ResolucaoDePeriodos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * O detalhe de uma categoria: as linhas cruas por tras de uma barra ou de uma
 * linha da tabela.
 *
 * O motor so sabe escolher a dimensao e as metricas declaradas; as colunas do
 * detalhe sao colunas BRUTAS do modelo, que nao pertencem a nenhuma das duas
 * listas. Em vez de forcar o motor por um caminho para que nao foi desenhado,
 * esta classe monta a MESMA cascata de filtros que ele aplicaria (consulta
 * base, filtros e periodo), mas sem agrupar: escolhe as colunas do detalhe,
 * sempre pela interseccao com as que o dominio declara (nunca o que esta
 * gravado no bloco, sem mais), e junta um filtro de igualdade ou de intervalo
 * pela categoria em que se carregou.
 *
 * Nenhum SQL composto a partir de texto de quem usa: so nomes de coluna e
 * valores declarados pelo proprio dominio.
 */
final class ConsultaDoDetalhe
{
    public function __construct(
        private readonly ResolucaoDePeriodos $periodos,
    ) {}

    /**
     * @return list<array<string, mixed>>|null null quando a dimensao e
     *                                         desconhecida ou o valor nao se interpreta: a pagina mostra "sem
     *                                         detalhe" em vez de rebentar.
     */
    public function correr(
        DefinicaoDeDominio $dominio,
        string $tenantId,
        BlocoDeRelatorio $bloco,
        string $valorDaDimensao,
        ?string $de,
        ?string $ate,
        int $limite = 200,
    ): ?array {
        $config = $bloco->config ?? [];
        $chaveDaDimensao = $config['dimensao'] ?? null;
        $dimensao = is_string($chaveDaDimensao) ? ($dominio->dimensoes()[$chaveDaDimensao] ?? null) : null;

        if ($dimensao === null) {
            return null;
        }

        $colunas = array_values(array_intersect(
            array_map('strval', (array) ($bloco->colunas_do_detalhe ?? [])),
            array_keys($dominio->colunasDoDetalhe()),
        ));

        if ($colunas === []) {
            return null;
        }

        $consulta = $dominio->consultaBase($tenantId);

        foreach ([$bloco->relatorio?->filtros ?? [], $bloco->filtros ?? []] as $regras) {
            if ($regras !== []) {
                QueryBuilderScope::make(rules: $regras, constraints: $dominio->restricoes())($consulta);
            }
        }

        $this->aplicarPeriodo($dominio, $consulta, $bloco, $de, $ate);

        if (! $this->aplicarFiltroDaDimensao($consulta, $dimensao, $valorDaDimensao)) {
            return null;
        }

        // As colunas com ponto sao de relacoes: essas carregam-se pela
        // relacao e leem-se com data_get, nunca por select.
        $directas = array_values(array_filter($colunas, fn (string $c): bool => ! str_contains($c, '.')));
        $relacionadas = array_values(array_filter($colunas, fn (string $c): bool => str_contains($c, '.')));

        if ($directas !== []) {
            $consulta->select(array_unique(array_merge($directas, [$consulta->getModel()->getKeyName()])));
        }

        foreach ($relacionadas as $caminho) {
            $consulta->with(substr($caminho, 0, (int) strrpos($caminho, '.')));
        }

        return $consulta->limit($limite)->get()
            ->map(function (Model $linha) use ($colunas): array {
                $valores = [];

                foreach ($colunas as $coluna) {
                    $valores[str_replace('.', '__', $coluna)] = data_get($linha, $coluna);
                }

                return $valores;
            })
            ->all();
    }

    private function aplicarPeriodo(
        DefinicaoDeDominio $dominio,
        Builder $consulta,
        BlocoDeRelatorio $bloco,
        ?string $de,
        ?string $ate,
    ): void {
        $datas = $bloco->relatorio?->datas ?? [];
        $periodo = $datas['periodo'] ?? null;

        if (! is_string($periodo) || $periodo === '') {
            return;
        }

        $colunas = (array) ($datas['colunas'] ?? []);
        $chave = $colunas[$bloco->dominio] ?? array_key_first($dominio->colunasDeData());
        $coluna = is_string($chave) ? ($dominio->colunasDeData()[$chave] ?? null) : null;

        if ($coluna === null) {
            return;
        }

        $intervalo = $this->periodos->resolver($periodo, $de ?? ($datas['de'] ?? null), $ate ?? ($datas['ate'] ?? null));

        if ($intervalo === null) {
            return;
        }

        $consulta->whereBetween($coluna->coluna, $intervalo);
    }

    /**
     * Categoria: igualdade directa, ou sem valor quando a linha agregada
     * juntou os registos vazios. Temporal: o intervalo do balde truncado, com
     * a MESMA truncagem que produziu o valor em que se carregou, do lado do
     * PHP, que aqui ja se conhece o valor exacto.
     */
    private function aplicarFiltroDaDimensao(Builder $consulta, DimensaoDeRelatorio $dimensao, string $valor): bool
    {
        if (! $dimensao->eTemporal()) {
            if ($valor === '') {
                $consulta->whereNull($dimensao->coluna);

                return true;
            }

            $consulta->where($dimensao->coluna, $valor);

            return true;
        }

        try {
            $data = CarbonImmutable::parse($valor, 'UTC');
        } catch (Throwable) {
            return false;
        }

        [$inicio, $fim] = match ($dimensao->chave) {
            'semana' => [$data->startOfWeek(), $data->endOfWeek()],
            'mes' => [$data->startOfMonth(), $data->endOfMonth()],
            'ano_nascimento' => [$data->startOfYear(), $data->endOfYear()],
            default => [$data->startOfDay(), $data->endOfDay()],
        };

        $consulta->whereBetween($dimensao->coluna, [$inicio, $fim]);

        return true;
    }
}
