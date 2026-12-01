<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Relatorios\Pages\CentroDeRelatorios;
use Filament\Relatorios\Pages\Relatorios\AssistenteDeRelatorio;
use Filament\Relatorios\Pages\Relatorios\VerRelatorio;
use Filament\Relatorios\RelatoriosPlugin;
use Filament\Relatorios\Resources\RelatorioResource;
use Illuminate\Support\Facades\Schema;

it('arranca o provider e junta a configuracao relatorios.*', function (): void {
    expect(config('relatorios.permissoes.ver_centro'))->toBe('View:CentroDeRelatorios')
        ->and(config('relatorios.permissoes.gerir'))->toBe('Gerir:Relatorio')
        ->and(config('relatorios.dominios'))->toBe([]);
});

it('o plugin tem o id relatorios e regista os ecras no painel', function (): void {
    $painel = Filament::getPanel('teste');

    expect(RelatoriosPlugin::make()->getId())->toBe('relatorios')
        ->and($painel->getPages())->toContain(CentroDeRelatorios::class, AssistenteDeRelatorio::class, VerRelatorio::class)
        ->and($painel->getResources())->toContain(RelatorioResource::class);
});

it('aceita trocar o ecra do centro por uma subclasse do projecto, sem duplicar', function (): void {
    $subclasse = get_class(new class extends CentroDeRelatorios {});

    $painel = Panel::make()->id('outro')->path('outro')
        ->pages([$subclasse])
        ->plugin(RelatoriosPlugin::make()->centro($subclasse));

    expect(array_count_values($painel->getPages())[$subclasse])->toBe(1)
        ->and($painel->getPages())->not->toContain(CentroDeRelatorios::class);
});

it('as migracoes do plugin criam as cinco tabelas', function (): void {
    foreach (['relatorios', 'blocos_relatorio', 'corridas_relatorio', 'agendamentos_relatorio', 'medidas_de_relatorio'] as $tabela) {
        expect(Schema::hasTable($tabela))->toBeTrue($tabela);
    }

    expect(Schema::hasColumn('blocos_relatorio', 'colunas_do_detalhe'))->toBeTrue();
});

it('o rollback das migracoes do plugin limpa as tabelas', function (): void {
    $migracao = require __DIR__.'/../../database/migrations/2026_10_28_210000_criar_tabelas_dos_relatorios.php';
    $migracao->down();

    expect(Schema::hasTable('relatorios'))->toBeFalse()
        ->and(Schema::hasTable('medidas_de_relatorio'))->toBeFalse();

    $migracao->up();
    expect(Schema::hasTable('relatorios'))->toBeTrue();
});
