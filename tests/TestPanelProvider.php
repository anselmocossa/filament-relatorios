<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests;

use Filament\Panel;
use Filament\PanelProvider;
use Filament\Relatorios\RelatoriosPlugin;
use Filament\Relatorios\Tests\Support\Automatica\ClienteDeTeste;
use Filament\Relatorios\Tests\Support\Automatica\ClienteDeTesteResource;
use Filament\Relatorios\Tests\Support\Automatica\Encomenda;
use Filament\Relatorios\Tests\Support\Automatica\EncomendaResource;
use Filament\Relatorios\Tests\Support\Automatica\PoliticaDasEncomendas;
use Filament\Relatorios\Tests\Support\Automatica\PoliticaDosClientes;
use Filament\Relatorios\Tests\Support\Automatica\VendaResource;
use Illuminate\Support\Facades\Gate;

class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('teste')
            ->default()
            ->path('teste')
            ->login()
            ->resources([EncomendaResource::class, ClienteDeTesteResource::class, VendaResource::class])
            ->plugin(RelatoriosPlugin::make());
    }

    public function boot(): void
    {
        Gate::policy(Encomenda::class, PoliticaDasEncomendas::class);
        Gate::policy(ClienteDeTeste::class, PoliticaDosClientes::class);
    }
}
