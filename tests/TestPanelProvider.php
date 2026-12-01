<?php

declare(strict_types=1);

namespace Filament\Reports\Tests;

use Filament\Panel;
use Filament\PanelProvider;
use Filament\Reports\ReportsPlugin;
use Filament\Reports\Tests\Support\Automatica\ClienteDeTeste;
use Filament\Reports\Tests\Support\Automatica\ClienteDeTesteResource;
use Filament\Reports\Tests\Support\Automatica\Encomenda;
use Filament\Reports\Tests\Support\Automatica\EncomendaResource;
use Filament\Reports\Tests\Support\Automatica\PoliticaDasEncomendas;
use Filament\Reports\Tests\Support\Automatica\PoliticaDosClientes;
use Filament\Reports\Tests\Support\Automatica\VendaResource;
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
            ->plugin(ReportsPlugin::make());
    }

    public function boot(): void
    {
        Gate::policy(Encomenda::class, PoliticaDasEncomendas::class);
        Gate::policy(ClienteDeTeste::class, PoliticaDosClientes::class);
    }
}
