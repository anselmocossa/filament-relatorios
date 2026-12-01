<?php

declare(strict_types=1);

namespace Filament\Relatorios\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * O que um relatorio e, como no store: uma tabela, um grafico, um painel de
 * varios blocos ou uma historia (os mesmos blocos, em sequencia, com texto).
 */
enum TipoRelatorio: string implements HasIcon, HasLabel
{
    case Tabela = 'tabela';
    case Grafico = 'grafico';
    case Painel = 'painel';
    case Historia = 'historia';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tabela => 'Tabela',
            self::Grafico => 'Gráfico',
            self::Painel => 'Painel',
            self::Historia => 'História',
        };
    }

    public function descricao(): string
    {
        return match ($this) {
            self::Tabela => 'Linhas e colunas, para ler e exportar.',
            self::Grafico => 'Um gráfico sobre uma dimensão e uma métrica.',
            self::Painel => 'Vários blocos no mesmo quadro: gráficos, tabelas e números.',
            self::Historia => 'Os mesmos blocos, um de cada vez, com texto a explicar.',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Tabela => 'heroicon-o-table-cells',
            self::Grafico => 'heroicon-o-chart-bar',
            self::Painel => 'heroicon-o-squares-2x2',
            self::Historia => 'heroicon-o-presentation-chart-line',
        };
    }
}
