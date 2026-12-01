<?php

declare(strict_types=1);

namespace Filament\Relatorios\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/** Cada bloco de um relatorio: uma tabela, um grafico, um numero ou texto. */
enum TipoBlocoRelatorio: string implements HasIcon, HasLabel
{
    case Tabela = 'tabela';
    case Grafico = 'grafico';
    case Numero = 'numero';
    case Texto = 'texto';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tabela => 'Tabela',
            self::Grafico => 'Gráfico',
            self::Numero => 'Número',
            self::Texto => 'Texto',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Tabela => 'heroicon-o-table-cells',
            self::Grafico => 'heroicon-o-chart-pie',
            self::Numero => 'heroicon-o-hashtag',
            self::Texto => 'heroicon-o-document-text',
        };
    }
}
