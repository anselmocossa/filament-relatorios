<?php

declare(strict_types=1);

namespace Filament\Relatorios;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Relatorios\Pages\CentroDeRelatorios;
use Filament\Relatorios\Pages\DefinicoesDosRelatorios;
use Filament\Relatorios\Pages\Relatorios\AssistenteDeRelatorio;
use Filament\Relatorios\Pages\Relatorios\Centro\TabelaDoCentro;
use Filament\Relatorios\Pages\Relatorios\Ver\TabelaDeAgendamentos;
use Filament\Relatorios\Pages\Relatorios\Ver\TabelaDeCorridas;
use Filament\Relatorios\Pages\Relatorios\Ver\TabelaDoDetalhe;
use Filament\Relatorios\Pages\Relatorios\Ver\TabelaDoDetalheDoBloco;
use Filament\Relatorios\Pages\Relatorios\VerRelatorio;
use Filament\Relatorios\Resources\RelatorioResource;
use Filament\Relatorios\Widgets\GraficoDoRelatorio;
use Filament\Relatorios\Widgets\IndicadorDoRelatorio;
use Filament\Relatorios\Widgets\TabelaDoRelatorio;

/**
 * O centro de relatorios num painel. Cada ecra pode ser trocado por uma
 * subclasse do projecto (migalhas, rotulos, chaves de permissao proprias):
 * a rota e a permissao do Shield vem do slug e do nome curto da classe, que
 * a subclasse mantem.
 */
class RelatoriosPlugin implements Plugin
{
    /** @var class-string<CentroDeRelatorios> */
    protected string $centro = CentroDeRelatorios::class;

    /** @var class-string<AssistenteDeRelatorio> */
    protected string $assistente = AssistenteDeRelatorio::class;

    /** @var class-string<VerRelatorio> */
    protected string $ver = VerRelatorio::class;

    /** @var class-string<RelatorioResource> */
    protected string $recurso = RelatorioResource::class;

    /** @var class-string<DefinicoesDosRelatorios> */
    protected string $definicoes = DefinicoesDosRelatorios::class;

    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'relatorios';
    }

    /** @param  class-string<CentroDeRelatorios>  $classe */
    public function centro(string $classe): static
    {
        $this->centro = $classe;

        return $this;
    }

    /** @param  class-string<AssistenteDeRelatorio>  $classe */
    public function assistente(string $classe): static
    {
        $this->assistente = $classe;

        return $this;
    }

    /** @param  class-string<VerRelatorio>  $classe */
    public function ver(string $classe): static
    {
        $this->ver = $classe;

        return $this;
    }

    /** @param  class-string<DefinicoesDosRelatorios>  $classe */
    public function definicoes(string $classe): static
    {
        $this->definicoes = $classe;

        return $this;
    }

    /** @param  class-string<RelatorioResource>  $classe */
    public function recurso(string $classe): static
    {
        $this->recurso = $classe;

        return $this;
    }

    public function register(Panel $panel): void
    {
        // Uma subclasse que o painel ja descobriu na pasta do projecto nao se
        // regista duas vezes (daria duas rotas com o mesmo nome).
        $panel->pages(array_values(array_diff([$this->centro, $this->assistente, $this->ver, $this->definicoes], $panel->getPages())));
        $panel->resources(array_values(array_diff([$this->recurso], $panel->getResources())));
        $panel->widgets(array_values(array_diff([
            GraficoDoRelatorio::class,
            IndicadorDoRelatorio::class,
            TabelaDoRelatorio::class,
        ], $panel->getWidgets())));
        $panel->livewireComponents([
            TabelaDoCentro::class,
            TabelaDeAgendamentos::class,
            TabelaDeCorridas::class,
            TabelaDoDetalhe::class,
            TabelaDoDetalheDoBloco::class,
        ]);
    }

    public function boot(Panel $panel): void {}
}
