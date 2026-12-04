<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Reports\Ligadores\Modulos;
use Filament\Reports\Pages\CentroDeRelatorios;
use Filament\Reports\Pages\DefinicoesDosRelatorios;
use Filament\Reports\Pages\Relatorios\AssistenteDeRelatorio;
use Filament\Reports\Pages\Relatorios\VerRelatorio;
use Filament\Reports\ReportsPlugin;
use Filament\Reports\Resources\RelatorioResource;
use Filament\Reports\Tests\Support\SoUmModulo;
use Filament\Reports\Tests\Support\Utilizador;
use Filament\Reports\Tests\Support\VendasDominio;

function painelCom(ReportsPlugin $plugin, string $id = 'fluente'): Panel
{
    $painel = Panel::make()->id($id)->path($id)->plugin($plugin);
    Filament::setCurrentPanel($painel);

    return $painel;
}

it('cada metodo do plugin sobrepoe a configuracao', function (): void {
    painelCom(ReportsPlugin::make()
        ->sources([VendasDominio::class])
        ->autoSources(false)
        ->includeModels(['App\Models\Venda'])
        ->excludeModels(['App\Models\User'])
        ->exportsDisk('relatorios')
        ->exportsFolder('exportacoes')
        ->keepRuns(5)
        ->rowsPerBlock(20)
        ->pdfRows(120)
        ->chartFont('/fonts/Inter.ttf')
        ->timezone('Africa/Maputo')
        ->userModel(Utilizador::class)
        ->singleTenantId('11111111-1111-1111-1111-111111111111')
        ->tenantLabel('escola')
        ->companyName('Loja Central')
        ->companySubtitle("Av. 25 de Setembro\nNUIT 400 123 456")
        ->companyLogo('images/logo.png')
        ->headerSettings(false)
        ->superAdminRole('dono')
        ->permissions(viewCenter: 'View:Reports', manage: 'Manage:Reports', settings: 'View:ReportSettings'));

    expect(config('reports.dominios'))->toBe([VendasDominio::class])
        ->and(config('reports.fonte_automatica.ligada'))->toBeFalse()
        ->and(config('reports.fonte_automatica.modelos.incluir'))->toBe(['App\Models\Venda'])
        ->and(config('reports.fonte_automatica.modelos.excluir'))->toBe(['App\Models\User'])
        ->and(config('reports.disco'))->toBe('relatorios')
        ->and(config('reports.pasta'))->toBe('exportacoes')
        ->and(config('reports.corridas_guardadas'))->toBe(5)
        ->and(config('reports.linhas_por_bloco'))->toBe(20)
        ->and(config('reports.linhas_no_pdf'))->toBe(120)
        ->and(config('reports.letra_dos_graficos'))->toBe('/fonts/Inter.ttf')
        ->and(config('reports.fuso'))->toBe('Africa/Maputo')
        ->and(config('reports.utilizador'))->toBe(Utilizador::class)
        ->and(config('reports.empresa_unica'))->toBe('11111111-1111-1111-1111-111111111111')
        ->and(config('reports.textos.empresa'))->toBe('escola')
        ->and(config('reports.cabecalho'))->toBe([
            'nome' => 'Loja Central',
            'subtitulo' => "Av. 25 de Setembro\nNUIT 400 123 456",
            'logotipo' => 'images/logo.png',
            'no_ecra' => false,
        ])
        ->and(config('reports.permissoes'))->toBe([
            'pode_tudo' => 'dono',
            'ver_centro' => 'View:Reports',
            'gerir' => 'Manage:Reports',
            'definicoes' => 'View:ReportSettings',
        ]);
});

it('sem metodos a configuracao fica como esta', function (): void {
    $antes = config('reports');

    painelCom(ReportsPlugin::make());

    expect(config('reports'))->toBe($antes);
});

it('uma permissao so mexe na chave que se passa', function (): void {
    painelCom(ReportsPlugin::make()->permissions(manage: 'Manage:Reports'));

    expect(config('reports.permissoes.gerir'))->toBe('Manage:Reports')
        ->and(config('reports.permissoes.ver_centro'))->toBe('View:CentroDeRelatorios')
        ->and(config('reports.permissoes.pode_tudo'))->toBe('super_admin');
});

it('as colunas escondidas somam-se a configuracao, nunca tiram o password', function (): void {
    painelCom(ReportsPlugin::make()
        ->hiddenColumns(['salary', 'password'])
        ->hiddenColumns(['nuit'], Utilizador::class));

    expect(config('reports.fonte_automatica.colunas_escondidas.*'))
        ->toBe(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'salary'])
        ->and(config('reports.fonte_automatica.colunas_escondidas.'.Utilizador::class))->toBe(['nuit']);
});

it('um ligador posto no plugin substitui a omissao, mesmo ja resolvido', function (): void {
    app(Modulos::class);

    painelCom(ReportsPlugin::make()->modules(SoUmModulo::class));

    expect(config('reports.ligadores.Modulos'))->toBe(SoUmModulo::class)
        ->and(app(Modulos::class))->toBeInstanceOf(SoUmModulo::class);
});

it('um ligador que nao cumpre o contrato e recusado', function (): void {
    ReportsPlugin::make()->files(SoUmModulo::class);
})->throws(InvalidArgumentException::class);

it('por omissao o centro nao vai ao menu', function (): void {
    painelCom(ReportsPlugin::make());

    expect(CentroDeRelatorios::shouldRegisterNavigation())->toBeFalse()
        ->and(CentroDeRelatorios::getNavigationIcon())->toBe('heroicon-o-chart-bar-square');
});

it('o menu do centro vem dos metodos do plugin', function (): void {
    painelCom(ReportsPlugin::make()
        ->registerNavigation()
        ->navigationLabel('Relatórios')
        ->navigationIcon('heroicon-o-document-chart-bar')
        ->activeNavigationIcon('heroicon-s-document-chart-bar')
        ->navigationGroup('Análise')
        ->navigationSort(5));

    expect(CentroDeRelatorios::shouldRegisterNavigation())->toBeTrue()
        ->and(CentroDeRelatorios::getNavigationLabel())->toBe('Relatórios')
        ->and(CentroDeRelatorios::getNavigationIcon())->toBe('heroicon-o-document-chart-bar')
        ->and(CentroDeRelatorios::getActiveNavigationIcon())->toBe('heroicon-s-document-chart-bar')
        ->and(CentroDeRelatorios::getNavigationGroup())->toBe('Análise')
        ->and(CentroDeRelatorios::getNavigationSort())->toBe(5);
});

it('o menu aceita closures, avaliadas quando o menu se monta', function (): void {
    $ligado = false;

    painelCom(ReportsPlugin::make()
        ->registerNavigation(function () use (&$ligado): bool {
            return $ligado;
        })
        ->navigationGroup(function () use (&$ligado): string {
            return 'Grupo '.($ligado ? 'ligado' : 'desligado');
        }));

    expect(CentroDeRelatorios::shouldRegisterNavigation())->toBeFalse();

    $ligado = true;

    expect(CentroDeRelatorios::shouldRegisterNavigation())->toBeTrue()
        ->and(CentroDeRelatorios::getNavigationGroup())->toBe('Grupo ligado');
});

it('companyLogo(false) tira o logotipo do sistema', function (): void {
    painelCom(ReportsPlugin::make()->companyLogo(false));

    expect(config('reports.cabecalho.logotipo'))->toBeFalse();
});

it('get devolve o plugin do painel actual', function (): void {
    $plugin = ReportsPlugin::make()->navigationGroup('Análise');
    painelCom($plugin);

    expect(ReportsPlugin::get())->toBe($plugin);
});

it('enabled false nao regista nada no painel nem mexe na configuracao', function (): void {
    $painel = painelCom(ReportsPlugin::make()->enabled(false)->exportsDisk('outro'));

    expect($painel->getPages())->toBe([])
        ->and($painel->getResources())->toBe([])
        ->and(config('reports.disco'))->toBeNull();
});

it('os ecras trocam-se pelos nomes em ingles e os nomes antigos continuam a funcionar', function (): void {
    $centro = get_class(new class extends CentroDeRelatorios {});
    $assistente = get_class(new class extends AssistenteDeRelatorio {});
    $ver = get_class(new class extends VerRelatorio {});
    $definicoes = get_class(new class extends DefinicoesDosRelatorios {});
    $recurso = get_class(new class extends RelatorioResource {});

    $novo = painelCom(ReportsPlugin::make()
        ->centerPage($centro)
        ->wizardPage($assistente)
        ->reportPage($ver)
        ->settingsPage($definicoes)
        ->resource($recurso), 'ingles');

    $antigo = painelCom(ReportsPlugin::make()->centro($centro)->recurso($recurso), 'antigo');

    expect($novo->getPages())->toBe([$centro, $assistente, $ver, $definicoes])
        ->and($novo->getResources())->toBe([$recurso])
        ->and($antigo->getPages())->toContain($centro)
        ->and($antigo->getResources())->toBe([$recurso]);
});
