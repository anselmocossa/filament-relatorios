<?php

declare(strict_types=1);

namespace Filament\Relatorios\Pages;

use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Relatorios\Acesso;
use Filament\Relatorios\Pages\Relatorios\AssistenteDeRelatorio;
use Filament\Relatorios\Pages\Relatorios\Centro\TabelaDoCentro;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/**
 * O centro de relatorios: a lista "Os meus" e "Da escola", porta unica para o
 * assistente e para a pagina do relatorio. Rota /admin/relatorios.
 *
 * SEM HasTable: a tabela vive num componente a parte, embutido por
 * EmbeddedTable, para a pagina manter o seu contentor de modais.
 *
 * A permissao que fecha esta pagina e a mesma que o registo de dominios usa
 * por dentro, para a pagina nunca responder diferente do que a sua propria
 * lista mostraria.
 */
class CentroDeRelatorios extends Page
{
    protected static ?string $slug = 'relatorios';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    public function getTitle(): string|Htmlable
    {
        return 'Centro de relatórios';
    }

    /** @return array<string|int, string> */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    public static function canAccess(): bool
    {
        $quem = auth()->user();

        if (! Acesso::eUtilizador($quem)) {
            return false;
        }

        return Acesso::verCentro($quem);
    }

    /** Criar, editar, duplicar e apagar: o mesmo portao do assistente. */
    public static function podeGerirRelatorios(): bool
    {
        $quem = auth()->user();

        if (! Acesso::eUtilizador($quem)) {
            return false;
        }

        return Acesso::gerir($quem);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(TabelaDoCentro::class),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('definicoes')
                ->label('Definições')
                ->color('gray')
                ->icon('heroicon-o-adjustments-horizontal')
                ->url(fn (): string => DefinicoesDosRelatorios::getUrl())
                ->visible(fn (): bool => DefinicoesDosRelatorios::podeDefinir(auth()->user())),
            Action::make('novo_relatorio')
                ->label('Novo relatório')
                ->color('success')
                ->icon('heroicon-o-plus')
                ->url(fn (): string => AssistenteDeRelatorio::getUrl())
                ->visible(fn (): bool => static::podeGerirRelatorios()),
        ];
    }
}
