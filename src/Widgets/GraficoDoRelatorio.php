<?php

declare(strict_types=1);

namespace Filament\Relatorios\Widgets;

use Filament\Relatorios\Servicos\DesenhadorDeBlocos;
use Filament\Relatorios\Widgets\Concerns\ConstroiBlocoDesenhavel;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use RuntimeException;

/**
 * O grafico de um bloco. A MESMA classe desenha a pre-visualizacao do
 * assistente e o bloco ja publicado. Nunca entra em getWidgets() de pagina
 * nenhuma: embute-se sempre a mao.
 *
 *     Livewire::make(GraficoDoRelatorio::class, ['bloco' => $bloco->id])
 *         ->key("grafico-{$bloco->id}");
 *
 *     Livewire::make(GraficoDoRelatorio::class, ['configuracao' => [...]])
 *         ->key($chaveQueMudaQuandoAConfiguracaoMuda);
 *
 * Sem nenhuma das duas preenchida, com um dominio sem autorizacao, ou com a
 * configuracao a meio da edicao, cai no estado vazio do proprio ChartWidget:
 * nunca lanca para fora do render().
 */
class GraficoDoRelatorio extends ChartWidget
{
    use ConstroiBlocoDesenhavel;

    protected static bool $isLazy = true;

    /**
     * O gráfico do assistente volta a montar quando a configuração muda.
     * A sondagem de 5s pedia updateChartData ao componente errado e derrubava a página.
     */
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 1;

    protected ?string $maxHeight = '280px';

    /** @var array<string, mixed>|null */
    private ?array $desenhado = null;

    protected function getType(): string
    {
        return (string) ($this->payload()['type'] ?? 'bar');
    }

    protected function getData(): array
    {
        return $this->payload()['data'] ?? ['labels' => [], 'datasets' => []];
    }

    public function getHeading(): string|Htmlable|null
    {
        return $this->payload()['heading'] ?? null;
    }

    protected function getOptions(): array
    {
        return $this->payload()['options'] ?? [];
    }

    /**
     * Guardado por instancia: as quatro chamadas acima partilham UMA corrida
     * do motor, nunca quatro.
     *
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        if ($this->desenhado !== null) {
            return $this->desenhado;
        }

        $bloco = $this->blocoDesenhavel();

        if ($bloco === null) {
            return $this->desenhado = [];
        }

        try {
            return $this->desenhado = app(DesenhadorDeBlocos::class)->grafico($bloco);
        } catch (RuntimeException) {
            // Falha fechada e calada: dominio sem autorizacao, configuracao a
            // meio da edicao, formula ainda invalida. Nunca rebenta a pagina.
            return $this->desenhado = [];
        }
    }
}
