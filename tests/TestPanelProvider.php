<?php

declare(strict_types=1);

namespace Filament\Relatorios\Tests;

use Filament\Panel;
use Filament\PanelProvider;
use Filament\Relatorios\RelatoriosPlugin;

class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('teste')
            ->default()
            ->path('teste')
            ->login()
            ->plugin(RelatoriosPlugin::make());
    }
}
