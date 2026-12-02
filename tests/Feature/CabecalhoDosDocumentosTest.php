<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Reports\Ligadores\CabecalhoDosDocumentos;
use Filament\Reports\Ligadores\Omissao\EmpresaUnica;
use Filament\Reports\Pages\DefinicoesDosRelatorios;
use Filament\Reports\Servicos\Cabecalho\DefinicoesDoCabecalho;
use Filament\Reports\Servicos\Cabecalho\Subtitulo;
use Filament\Reports\Servicos\ServicoDeCorridas;
use Filament\Reports\Tests\Support\CabecalhoDaCasa;
use Filament\Reports\Tests\Support\Cenario;
use Filament\Reports\Tests\Support\Utilizador;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\RichText\Run;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

const LOGOTIPO_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 20"><style>.a{fill:#46351c}</style><rect class="a" width="100" height="20"/></svg>';

beforeEach(function (): void {
    Storage::fake('reports-test');
    config()->set('reports.disco', 'reports-test');
});

afterEach(function (): void {
    File::delete(public_path('images/logotipo-de-teste.svg'));
});

/** Um PNG verdadeiro (o GD desenha-o), com a largura e a altura dadas. */
function pngDeTeste(int $largura = 120, int $altura = 40): string
{
    // O ficheiro falso apaga-se quando o objecto morre: le-se antes.
    $ficheiro = UploadedFile::fake()->image('logo.png', $largura, $altura);

    return (string) file_get_contents($ficheiro->getPathname());
}

/** O logotipo do painel como no demo: um SVG da pasta public, por endereco. */
function painelComLogotipoSvg(): void
{
    File::ensureDirectoryExists(public_path('images'));
    File::put(public_path('images/logotipo-de-teste.svg'), LOGOTIPO_SVG);
    Filament::getPanel('teste')->brandLogo(url('images/logotipo-de-teste.svg'));
}

/** Grava um logotipo carregado na pasta da empresa unica e devolve o caminho. */
function logotipoCarregado(string $conteudo): string
{
    $caminho = app(DefinicoesDoCabecalho::class)->pasta(EmpresaUnica::ID).'/logo.png';
    Storage::disk('reports-test')->put($caminho, $conteudo);

    return $caminho;
}

function contaDoCabecalho(): Utilizador
{
    return Cenario::conta(['View:CentroDeRelatorios', 'Gerir:Relatorio', 'View:DefinicoesDosRelatorios', 'ViewAny:Encomenda', 'ViewAny:Venda']);
}

function excelDoRelatorio(): Spreadsheet
{
    $quem = Cenario::conta();
    test()->actingAs($quem);
    Cenario::vendas();
    $relatorio = Cenario::relatorio($quem);

    $xlsx = app(ServicoDeCorridas::class)->lancarEProcessar($relatorio, 'xlsx', (int) $quem->getKey());

    return IOFactory::load(Storage::disk('reports-test')->path($xlsx->ficheiro));
}

it('sem nada gravado: o nome da empresa, sem subtitulo, e o logotipo do painel', function (): void {
    painelComLogotipoSvg();
    $cabecalho = app(CabecalhoDosDocumentos::class);

    expect($cabecalho->nome(EmpresaUnica::ID))->toBe('Empresa de Teste')
        ->and($cabecalho->subtitulo(EmpresaUnica::ID))->toBeNull()
        ->and($cabecalho->logotipoParaPdf())->toBe('data:image/svg+xml;base64,'.base64_encode(LOGOTIPO_SVG));
});

it('o plugin ganha ao painel, e o que a empresa grava ganha ao plugin', function (): void {
    painelComLogotipoSvg();
    config()->set('reports.cabecalho', [
        'nome' => 'Nome do Plugin',
        'subtitulo' => "Av. 25 de Setembro\nNUIT 400 & 123",
        'logotipo' => false,
        'no_ecra' => true,
    ]);
    $cabecalho = app(CabecalhoDosDocumentos::class);

    expect($cabecalho->nome(EmpresaUnica::ID))->toBe('Nome do Plugin')
        ->and($cabecalho->subtitulo(EmpresaUnica::ID)?->toHtml())->toBe('Av. 25 de Setembro<br>NUIT 400 &amp; 123')
        ->and($cabecalho->logotipoParaPdf())->toBeNull();

    app(DefinicoesDoCabecalho::class)->gravar(EmpresaUnica::ID, [
        'nome' => 'Nome Gravado',
        'subtitulo' => '<p>Maputo</p><p><strong>NUIT</strong> 1</p>',
        'logotipo' => DefinicoesDoCabecalho::OUTRO,
        'ficheiro' => logotipoCarregado(pngDeTeste()),
    ]);

    expect($cabecalho->nome(EmpresaUnica::ID))->toBe('Nome Gravado')
        ->and($cabecalho->subtitulo(EmpresaUnica::ID)?->toHtml())->toBe('Maputo<br><strong>NUIT</strong> 1')
        ->and($cabecalho->logotipoParaPdf())->toStartWith('data:image/png;base64,');
});

it('sem logotipo escolhido no ecra, nem o do painel sai', function (): void {
    painelComLogotipoSvg();
    app(DefinicoesDoCabecalho::class)->gravar(EmpresaUnica::ID, ['logotipo' => DefinicoesDoCabecalho::NENHUM]);

    expect(app(CabecalhoDosDocumentos::class)->logotipoParaPdf())->toBeNull();
});

it('o subtitulo so guarda negrito, italico e sublinhado, linha a linha', function (): void {
    $html = '<p onclick="x">Av. <script>alert(1)</script><b style="color:red">NUIT</b> <img src="http://exemplo.test/x.png"><a href="http://exemplo.test">ligação</a></p>'
        .'<h2>Título <em>grande</em></h2><p><br></p><p><u>um</u><br>dois</p>';

    expect(Subtitulo::linhas($html))->toBe(['Av. <b>NUIT</b> ligação', 'Título <em>grande</em>', '<u>um</u>', 'dois'])
        ->and(Subtitulo::linhas('<p><b>um<br>dois</b></p>'))->toBe(['<b>um</b>', 'dois'])
        ->and(Subtitulo::linhas("Rua A & B\n\n Maputo "))->toBe(['Rua A &amp; B', 'Maputo'])
        ->and(Subtitulo::paraGuardar('<p></p><p>&nbsp;</p>'))->toBeNull();
});

it('o Excel leva o logotipo carregado em A1, o nome ao lado e o subtitulo por baixo; os dados descem', function (): void {
    app(DefinicoesDoCabecalho::class)->gravar(EmpresaUnica::ID, [
        'nome' => 'Loja Central',
        'subtitulo' => '<p>Av. 25 de Setembro</p><p><strong>NUIT</strong> 400 123 456</p>',
        'logotipo' => DefinicoesDoCabecalho::OUTRO,
        'ficheiro' => logotipoCarregado(pngDeTeste(600, 120)),
    ]);

    $folha = excelDoRelatorio()->getSheet(0);
    $nuit = $folha->getCell('B4')->getValue();
    $negrito = collect($nuit instanceof RichText ? $nuit->getRichTextElements() : [])
        ->first(fn ($parte): bool => $parte instanceof Run && $parte->getText() === 'NUIT');

    expect($folha->getDrawingCollection())->toHaveCount(1)
        ->and($folha->getCell('B1')->getValue())->toBe('Loja Central')
        ->and((string) $folha->getCell('B3')->getValue())->toBe('Av. 25 de Setembro')
        ->and((string) $nuit)->toBe('NUIT 400 123 456')
        ->and($negrito?->getFont()?->getBold())->toBeTrue()
        ->and($folha->getCell('A6')->getValue())->toBe('Relatório')
        // O logotipo largo (600 x 120) fica com 200 pixeis: a coluna A cresce para ele.
        ->and($folha->getColumnDimension('A')->getWidth())->toBeGreaterThanOrEqual(30.0);
});

it('com o logotipo do sistema em SVG o Excel sai so com o nome, em A1', function (): void {
    painelComLogotipoSvg();

    $folha = excelDoRelatorio()->getSheet(0);

    expect($folha->getDrawingCollection())->toHaveCount(0)
        ->and($folha->getCell('A1')->getValue())->toBe('Empresa de Teste')
        ->and($folha->getCell('A4')->getValue())->toBe('Relatório');
});

it('o PDF mostra o subtitulo com as marcas e o logotipo; o texto de outro ligador sai escapado', function (): void {
    app(DefinicoesDoCabecalho::class)->gravar(EmpresaUnica::ID, [
        'subtitulo' => '<p>Maputo</p><p><strong>NUIT</strong> 1</p>',
        'logotipo' => DefinicoesDoCabecalho::OUTRO,
        'ficheiro' => logotipoCarregado(pngDeTeste()),
    ]);

    $html = fn (CabecalhoDosDocumentos $cabecalho): string => view('reports::pdf.relatorio', [
        'empresa' => [
            'nome' => $cabecalho->nome(EmpresaUnica::ID),
            'subtitulo' => $cabecalho->subtitulo(EmpresaUnica::ID),
            'logotipo' => $cabecalho->logotipoParaPdf(),
        ],
        'relatorio' => ['nome' => 'Vendas', 'descricao' => null, 'tipo' => 'Painel', 'autor' => 'Ana', 'gerado_em' => '02/12/2026 10:00'],
        'blocos' => [],
    ])->render();

    expect($html(app(CabecalhoDosDocumentos::class)))
        ->toContain('Maputo<br><strong>NUIT</strong> 1')
        ->toContain('src="data:image/png;base64,')
        ->and($html(new CabecalhoDaCasa))
        ->toContain('Casa &amp; Filhos')
        ->toContain('Rua &lt;A&gt; &amp; B');
});

it('o ecra grava o cabecalho: nome, subtitulo e logotipo carregado', function (): void {
    $this->actingAs(contaDoCabecalho());

    Livewire::test(DefinicoesDosRelatorios::class)
        ->assertSee('Cabeçalho dos documentos')
        ->fillForm([
            'cabecalho.nome' => 'Loja Central',
            'cabecalho.subtitulo' => '<p>Av. 25 de Setembro</p><p><strong>NUIT</strong> 400 123 456</p>',
            'cabecalho.logotipo' => DefinicoesDoCabecalho::OUTRO,
            'cabecalho.ficheiro' => UploadedFile::fake()->image('logo.png', 300, 100),
        ])
        ->callAction('guardar')
        ->assertHasNoFormErrors()
        ->assertNotified('Definições guardadas');

    $gravado = app(DefinicoesDoCabecalho::class)->da(EmpresaUnica::ID);

    expect($gravado['nome'])->toBe('Loja Central')
        ->and($gravado['subtitulo'])->toBe('<p>Av. 25 de Setembro</p><p><strong>NUIT</strong> 400 123 456</p>')
        ->and($gravado['logotipo'])->toBe(DefinicoesDoCabecalho::OUTRO)
        ->and($gravado['ficheiro'])->toStartWith('reports/'.EmpresaUnica::ID.'/logotipo/')
        ->and(Storage::disk('reports-test')->exists((string) $gravado['ficheiro']))->toBeTrue();
});

it('o ecra recusa mais de 3 linhas no subtitulo e outro logotipo sem ficheiro', function (): void {
    $this->actingAs(contaDoCabecalho());

    Livewire::test(DefinicoesDosRelatorios::class)
        ->fillForm([
            'cabecalho.subtitulo' => '<p>1</p><p>2</p><p>3</p><p>4</p>',
            'cabecalho.logotipo' => DefinicoesDoCabecalho::OUTRO,
        ])
        ->callAction('guardar')
        ->assertHasFormErrors(['cabecalho.subtitulo', 'cabecalho.ficheiro']);

    expect(app(DefinicoesDoCabecalho::class)->da(EmpresaUnica::ID)['subtitulo'])->toBeNull();
});

it('voltar ao logotipo do sistema apaga o ficheiro carregado; um ficheiro de outra empresa nunca fica', function (): void {
    $definicoes = app(DefinicoesDoCabecalho::class);
    $caminho = logotipoCarregado(pngDeTeste());
    $definicoes->gravar(EmpresaUnica::ID, ['logotipo' => DefinicoesDoCabecalho::OUTRO, 'ficheiro' => $caminho]);

    $definicoes->gravar(EmpresaUnica::ID, ['logotipo' => DefinicoesDoCabecalho::DO_SISTEMA]);

    expect(Storage::disk('reports-test')->exists($caminho))->toBeFalse();

    $definicoes->gravar(EmpresaUnica::ID, ['logotipo' => DefinicoesDoCabecalho::OUTRO, 'ficheiro' => 'reports/outra-empresa/logotipo/logo.png']);

    expect($definicoes->da(EmpresaUnica::ID)['ficheiro'])->toBeNull();
});

it('com um ligador de cabecalho do projecto, ou com headerSettings(false), a seccao nao aparece', function (): void {
    $this->actingAs(contaDoCabecalho());

    config()->set('reports.cabecalho.no_ecra', false);
    Livewire::test(DefinicoesDosRelatorios::class)->assertDontSee('Cabeçalho dos documentos');

    config()->set('reports.cabecalho.no_ecra', true);
    config()->set('reports.ligadores.CabecalhoDosDocumentos', CabecalhoDaCasa::class);
    app()->forgetInstance(CabecalhoDosDocumentos::class);
    Livewire::test(DefinicoesDosRelatorios::class)->assertDontSee('Cabeçalho dos documentos');
});

it('o ecra avisa quando o logotipo do sistema e SVG', function (): void {
    painelComLogotipoSvg();
    $this->actingAs(contaDoCabecalho());

    Livewire::test(DefinicoesDosRelatorios::class)
        ->assertSee('O logótipo do sistema é SVG')
        ->assertSee('data:image/svg+xml;base64,', escape: false);
});
