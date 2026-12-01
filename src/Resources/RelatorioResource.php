<?php

declare(strict_types=1);

namespace Filament\Relatorios\Resources;

use Filament\Relatorios\Acesso;
use Filament\Relatorios\Models\Relatorio;
use Filament\Relatorios\Resources\RelatorioResource\Pages\Abrir;
use Filament\Resources\Resource;

/**
 * Um relatorio guardado e um recurso (nome, filtros, blocos, quem ve).
 * O centro continua a ser o ecra. As chaves ja gravadas nascem neste cartao.
 */
class RelatorioResource extends Resource
{
    protected static ?string $model = Relatorio::class;

    protected static ?string $slug = 'relatorios-guardados';

    protected static ?string $navigationLabel = 'Relatórios';

    protected static ?string $modelLabel = 'relatório';

    protected static ?string $pluralModelLabel = 'relatórios';

    protected static bool $shouldRegisterNavigation = false;

    protected static bool $isGloballySearchable = false;

    public static function canViewAny(): bool
    {
        $quem = auth()->user();

        return Acesso::verCentro($quem);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Abrir::route('/'),
        ];
    }
}
