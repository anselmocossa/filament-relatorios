<?php

declare(strict_types=1);

namespace Filament\Relatorios\Resources\RelatorioResource\Pages;

use Filament\Relatorios\Pages\CentroDeRelatorios;
use Filament\Relatorios\Resources\RelatorioResource;
use Filament\Resources\Pages\Page;

/** A morada do recurso abre o centro de relatorios. */
class Abrir extends Page
{
    protected static string $resource = RelatorioResource::class;

    protected string $view = 'filament-panels::pages.page';

    public function mount(): void
    {
        $this->redirect(CentroDeRelatorios::getUrl());
    }
}
