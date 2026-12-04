# Filament Reports

[![Latest Version on Packagist](https://img.shields.io/packagist/v/anselmocossa/filament-reports.svg?style=flat-square)](https://packagist.org/packages/anselmocossa/filament-reports)
[![Total Downloads](https://img.shields.io/packagist/dt/anselmocossa/filament-reports.svg?style=flat-square)](https://packagist.org/packages/anselmocossa/filament-reports)
[![License](https://img.shields.io/packagist/l/anselmocossa/filament-reports.svg?style=flat-square)](LICENSE.md)

<img src="https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/directory-cover-screenshot.jpg" alt="Filament Reports: revenue and orders dashboard with line and donut charts" class="filament-hidden">

A report centre for Filament panels. Your users build their own reports in a step-by-step wizard (tables, charts, numbers and text blocks), open them in the panel, export them to PDF and Excel, and schedule them by e-mail. Every resource in your panel can be a data source with no code at all, and you can declare richer sources by hand when you need them.

It started as the report centre of a school management product and runs in production there.

> **Language:** the package name, namespace, routes, commands, configuration keys and this guide are in English. The user interface and the internal class names are in Portuguese (Mozambique and Portugal). Translation catalogs are planned; see [Localization](#localization).

## Screenshots

![Report centre](https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/report-center.png)
*The report centre: every report the user can see, with its data sources, type, audience, author and actions.*

![Choosing the data source](https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/wizard-sources.png)
*The wizard's source picker. "Fontes da casa" are the sources you declare; below them, every panel resource grouped like the navigation menu (Blog, HR, Shop...), with its column count. Tick fields to add columns.*

![Wizard preview](https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/wizard-preview.png)
*The preview step runs the real query before the report is published.*

![A chart report](https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/report.png)
*A published chart, built on the automatic "Expenses" source with no code.*

![Dark mode](https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/report-dark.png)
*The same report in dark mode.*

![A dashboard with several blocks](https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/dashboard.png)
*A dashboard ("Painel") mixing number, line, donut and bar blocks, and a declared source with an automatic one.*

![PDF export](https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/export-pdf.png)
*The PDF that dashboard exports: the company header (logo, name and a three-line subtitle), the numbers and the charts first, then the values behind each chart.*

![Excel export](https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/export-excel.png)
*The Excel export of the same dashboard, opened in Microsoft Excel: the same header with the logo, a summary sheet, native Excel charts and one sheet per block with its values.*

![Document header settings](https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/settings-header.png)
*Each company sets its document header: the name, a subtitle with bold, italic and underline, and the logo (the system's, another one, or none).*

![Report settings](https://raw.githubusercontent.com/anselmocossa/filament-reports/main/art/settings.png)
*Per-tenant settings: turn the automatic source on or off, choose which screens take part and which columns stay hidden.*

## Features

- **Report wizard**: general information, blocks, filters, dates, detail, preview and summary, with drafts and publishing.
- **Four report types**: table, chart, dashboard (several blocks) and story (several blocks with text between them).
- **Four block types**: table, chart (bar, line, donut, bar and line), number and text.
- **Automatic sources**: every panel resource with a list page becomes a data source, using the columns its table shows and the resource's own query. Only users who can open the resource can use its source.
- **Declared sources**: a small PHP class gives you full control over dimensions, measures, relations, date columns, drill-down columns and filters.
- **Table tools**: computed columns (`+ - * /` and parentheses over measures), aggregates, a rank column ("Lugar") with ties, multi-level sorting and column ordering.
- **Dates and periods**: today, yesterday, last 7 days, this month, last month, this quarter, this year, a fixed range or "ask when opening", plus periods of your own (a school year, a fiscal year) through a binding.
- **Drill-down**: open the records behind any row.
- **Exports**: PDF (dompdf) and Excel (Laravel Excel 3.1 or 4), generated on the queue and kept as runs per report.
- **Document header**: each company sets the name, a short rich subtitle and the logo of its PDF and Excel documents; the logo is the panel's by default.
- **Schedules**: send a report by e-mail daily, weekly or monthly, as PDF or Excel.
- **Audiences**: private, the whole organisation (anyone with access to the data used), or chosen roles.
- **Single or multi-tenant**: works with one company or many; every query is scoped to the tenant explicitly.
- **Databases**: PostgreSQL, SQL Server and SQLite.
- **Configured on the plugin**: menu, sources, bindings, permissions and exports through methods on `ReportsPlugin::make()`, or in `config/reports.php`.
- **Bindings**: six small contracts for what changes from project to project (tenant, modules, files, document header, periods, approval rule), each with a default that works out of the box.

## Requirements

- PHP 8.2+
- Filament 5.0+
- Laravel (Illuminate contracts/support) 11.0+, 12.0+ or 13.0+
- PostgreSQL, SQL Server or SQLite. MySQL and MariaDB are not supported yet (date grouping uses `DATE_TRUNC`).
- A queue worker for exports and schedules (the `sync` driver works for small installs).
- Optional: `spatie/laravel-permission` for role-based audiences and the permission names below.

## Installation

Install the package via Composer:

```bash
composer require anselmocossa/filament-reports
```

Publish the config file and the migrations, then migrate:

```bash
php artisan vendor:publish --tag="reports-config"
php artisan vendor:publish --tag="reports-migrations"
php artisan migrate
```

The migrations are only published, never loaded automatically, so a project that already has the tables is not migrated twice.

Register the plugin in your panel provider:

```php
use Filament\Reports\ReportsPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(ReportsPlugin::make());
}
```

The report centre is now at `/reports` in that panel. To put it in the navigation menu and adjust the rest, see [Configuring the plugin](#configuring-the-plugin).

### Scheduler and queue

Add the two commands to your scheduler, for example in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('reports:run-schedules')->everyFiveMinutes();
Schedule::command('reports:prune-runs')->daily();
```

`reports:run-schedules` sends the scheduled reports that are due. `reports:prune-runs` deletes old export runs, keeping the last `corridas_guardadas` per report. Exports run as queued jobs, so keep a worker running (`php artisan queue:work`).

## Configuring the plugin

Everything can be set on the plugin itself, in the panel provider:

```php
use App\Filament\Reports\OrdersSource;
use App\Models\Employee;
use App\Reports\CompanyLetterhead;
use Filament\Reports\ReportsPlugin;

->plugin(
    ReportsPlugin::make()
        // Navigation (off by default)
        ->registerNavigation()
        ->navigationLabel('Reports')
        ->navigationIcon('heroicon-o-chart-bar-square')
        ->navigationGroup('Analytics')
        ->navigationSort(5)

        // Data sources
        ->sources([OrdersSource::class])
        ->excludeModels([App\Models\User::class])
        ->hiddenColumns(['salary'], Employee::class)

        // Bindings, permissions and exports
        ->documentHeader(CompanyLetterhead::class)
        ->permissions(viewCenter: 'View:Reports', manage: 'Manage:Reports')
        ->exportsDisk('s3')
        ->timezone('Africa/Maputo')
)
```

A method wins over the same key in `config/reports.php`, and anything you do not set keeps the config value, so both styles work together. Navigation is read per panel. The other options are application-wide, because the scheduled commands and the queued exports read them outside any panel: set them on one panel only.

| Method | Config key | Purpose |
|---|---|---|
| `registerNavigation(bool\|Closure $condition = true)` | n/a | Show the report centre in the navigation menu (default: hidden) |
| `navigationLabel()`, `navigationIcon()`, `activeNavigationIcon()`, `navigationGroup()`, `navigationSort()` | n/a | The menu item; each accepts a value or a `Closure` |
| `enabled(bool $condition = true)` | n/a | `false` registers nothing in the panel |
| `sources(array $sources)` | `dominios` | Declared sources |
| `autoSources(bool $condition = true)` | `fonte_automatica.ligada` | Turn automatic sources on or off |
| `includeModels(array $models)` | `fonte_automatica.modelos.incluir` | Only these models or resources become sources |
| `excludeModels(array $models)` | `fonte_automatica.modelos.excluir` | These models or resources never become sources |
| `hiddenColumns(array $columns, ?string $model = null)` | `fonte_automatica.colunas_escondidas` | Columns that never reach a report, for every model or for one. They are **added** to the config list, so `password` and the other defaults always stay hidden |
| `tenant()`, `modules()`, `files()`, `documentHeader()`, `periods()`, `approvalRule()` | `ligadores.*` | Replace a [binding](#bindings); the class must implement the binding's contract |
| `permissions(?string $viewCenter, ?string $manage, ?string $settings)` | `permissoes.*` | Permission names; only the ones you pass change |
| `superAdminRole(string $role)` | `permissoes.pode_tudo` | The role that sees and manages everything |
| `exportsDisk(string $disk)`, `exportsFolder(string $folder)` | `disco`, `pasta` | Where exports are stored |
| `keepRuns(int $runs)` | `corridas_guardadas` | Export runs kept per report |
| `rowsPerBlock(int $rows)` | `linhas_por_bloco` | Row ceiling a table block shows at once |
| `pdfRows(int $rows)` | `linhas_no_pdf` | Row ceiling of each table in the PDF; the Excel keeps every row |
| `chartFont(string $path)` | `letra_dos_graficos` | TrueType font for charts in PDF |
| `timezone(string $timezone)` | `fuso` | Time zone of report dates |
| `userModel(string $model)` | `utilizador` | User model for authors and recipients |
| `singleTenantId(string $id)` | `empresa_unica` | Tenant id when the project has a single company |
| `tenantLabel(string $label)` | `textos.empresa` | The word for "company" in the interface (a school, a shop) |
| `companyName()`, `companySubtitle()`, `companyLogo()`, `headerSettings()` | `cabecalho.*` | The [document header](#document-header) when the company saves none, and whether the screen shows its section |
| `centerPage()`, `wizardPage()`, `reportPage()`, `settingsPage()`, `resource()` | n/a | Replace a page or the resource, see [Customization](#customization) |

## Data sources

### Automatic sources

Out of the box, every resource in the panel with a list page is a source:

- the columns its table shows become categories (text, boolean, enum, `belongsTo` relation), measures (sum, average, minimum and maximum), dates (by day, week, month and year) and drill-down columns, with the labels of the screen;
- there is always a count;
- the query is the resource's `getEloquentQuery()`, and with tenants it is filtered by the requested tenant;
- only users who pass the resource's `canViewAny()` see the source.

Columns computed only on screen, `$hidden` attributes, JSON and binary columns are left out, and so are resources that come from other packages unless you list them in `modelos.incluir`. A declared source that also implements `Filament\Reports\Motor\TemModelo` and returns the same model replaces the automatic one.

You set the ceiling in `config/reports.php`, or with `autoSources()`, `includeModels()`, `excludeModels()` and `hiddenColumns()` on the plugin:

```php
'fonte_automatica' => [
    'ligada' => true, // false turns automatic sources off for everyone
    'modelos' => [
        'incluir' => [], // empty: every resource of the project
        'excluir' => [], // models or resources that never take part
    ],
    'colunas_escondidas' => [
        '*' => ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'],
        // App\Models\Customer::class => ['tax_number'],
    ],
],
```

Inside that ceiling, an administrator chooses per tenant on the **Definições dos relatórios** screen (the "Definições" button in the centre): turn everything on or off, which screens take part and which columns stay hidden. A report whose source is turned off stays in the list with a warning and does not run; its schedules wait and resume when the source comes back.

### Declared sources

When you want named measures, relations, custom labels or filters, implement `Filament\Reports\Motor\DefinicaoDeDominio` and register the class in `config/reports.php`:

```php
'dominios' => [
    App\Filament\Reports\OrdersSource::class,
],
```

A source for the shop orders of the Filament demo:

```php
namespace App\Filament\Reports;

use App\Models\Shop\Order;
use Filament\QueryBuilder\Constraints\NumberConstraint;
use Filament\Reports\Motor\DefinicaoDeDominio;
use Filament\Reports\Motor\DTO\ColunaDeData;
use Filament\Reports\Motor\DTO\DimensaoDeRelatorio;
use Filament\Reports\Motor\DTO\MetricaDeRelatorio;
use Filament\Reports\Sql\Dialecto;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

final class OrdersSource implements DefinicaoDeDominio
{
    public function chave(): string { return 'orders'; }

    public function rotulo(): string { return 'Orders'; }

    public function descricao(): string { return 'Shop orders: status, shipping, currency and date.'; }

    public function icone(): string { return 'heroicon-o-shopping-bag'; }

    public function modulo(): UnitEnum | string | null { return null; }

    public function permissao(): string { return 'ViewAny:Order'; }

    public function dimensoes(): array
    {
        return collect([
            new DimensaoDeRelatorio('status', 'Status', 'status'),
            new DimensaoDeRelatorio('shipping', 'Shipping', 'shipping_method', rotuloVazio: 'No shipping'),
            new DimensaoDeRelatorio('month', 'Month', 'created_at', DimensaoDeRelatorio::TEMPORAL, Dialecto::truncarData('month', 'created_at')),
        ])->keyBy('chave')->all();
    }

    public function metricas(): array
    {
        return collect([
            new MetricaDeRelatorio('orders', 'Orders', 'id', [MetricaDeRelatorio::CONTAR]),
            new MetricaDeRelatorio('total', 'Total', 'total_price'),
        ])->keyBy('chave')->all();
    }

    public function relacoes(): array { return []; }

    public function camposCalculaveis(): array { return ['total']; }

    public function colunasDeData(): array
    {
        return collect([new ColunaDeData('ordered', 'Order date', 'created_at')])->keyBy('chave')->all();
    }

    public function colunasDoDetalhe(): array
    {
        return ['number' => 'Number', 'status' => 'Status', 'total_price' => 'Total', 'created_at' => 'Date'];
    }

    public function consultaBase(string $tenantId): Builder
    {
        return Order::query(); // scope it to $tenantId when your app has tenants
    }

    public function restricoes(): array
    {
        return [NumberConstraint::make('total_price')->label('Total')];
    }
}
```

What each method gives the wizard:

| Method | Purpose |
|---|---|
| `chave()`, `rotulo()`, `descricao()`, `icone()` | Key, label, description and icon of the source |
| `modulo()` | The module the source belongs to; hidden when the `Modulos` binding says it is off |
| `permissao()` | The permission a user needs to use the source |
| `dimensoes()` | Categories to group by (`CATEGORIA` or `TEMPORAL`) |
| `metricas()` | Measures and the aggregations each allows (`SOMA`, `MEDIA`, `CONTAR`, `MINIMO`, `MAXIMO`, `CONTAR_DISTINTOS`, `PERCENTAGEM`) |
| `relacoes()` | Navigable relations, used by the filters step and the drill-down columns |
| `camposCalculaveis()` | Measures allowed in computed columns |
| `colunasDeData()` | Date columns the period filter can use |
| `colunasDoDetalhe()` | Columns of the drill-down table |
| `consultaBase($tenantId)` | The base query, already scoped to the tenant |
| `restricoes()` | Filament Query Builder constraints for the filters step |

Use `Filament\Reports\Sql\Dialecto::truncarData()` for date grouping: it writes the right SQL for PostgreSQL, SQL Server and SQLite.

## Document header

Every PDF and Excel export opens with a header: the logo, the company name, the report title and
a subtitle of up to three lines (an address, a tax number, a phone). An administrator sets it per
tenant in the **Cabeçalho dos documentos** section of the **Definições dos relatórios** screen:

- **Nome da empresa**: empty uses the name of the system;
- **Subtítulo**: a small rich editor with bold, italic, underline, undo and redo. Each paragraph
  is one line; anything beyond these marks is stripped before it is saved;
- **Logótipo**: *Do sistema* (the panel's `brandLogo`, shown next to the option), *Outro
  logótipo* (a PNG or JPG up to 1 MB, kept on the exports disk) or *Sem logótipo*.

What the company does not save comes from the plugin, and then from the tenant name and the
panel logo:

```php
ReportsPlugin::make()
    ->companyName('Loja Central')
    ->companySubtitle("Av. 25 de Setembro, 1230, Maputo\n<b>NUIT</b> 400 123 456")
    ->companyLogo('images/letterhead-logo.png') // null: the panel logo; false: no logo
    ->headerSettings(); // false hides the section from the screen
```

The subtitle takes plain text (one line per line break) or HTML with `<b>`, `<i>` and `<u>`. The
logo is a path or URL inside `public`; remote images are never fetched.

In Excel the logo sits in A1 with the name and the title beside it, and each subtitle line gets a
row of its own before the data. Excel only embeds PNG, JPG, GIF and WebP: an SVG logo goes into
the PDF, and the Excel shows the name alone (the screen says so and suggests uploading a PNG).

The section belongs to the default header binding. If you replace `CabecalhoDosDocumentos` with a
class of your own, that class decides the header and the section is hidden.

## Bindings

Everything the centre asks your project goes through a binding in `Filament\Reports\Ligadores`. Each has a default; to replace one, pass your class to the plugin method or point its key in `reports.ligadores` to it.

| Binding | Plugin method | What it answers | Default |
|---|---|---|---|
| `Empresa` | `tenant()` | Current tenant, tenant scoping and filling | A single company (`EmpresaUnica`) |
| `Modulos` | `modules()` | Whether a source's module is on | Every module on |
| `Ficheiros` | `files()` | Disk and folder for exported files | `reports.disco`, one folder per tenant |
| `CabecalhoDosDocumentos` | `documentHeader()` | Name, subtitle and logo on PDF and Excel | What the company saves on the settings screen, then the plugin, then the tenant name and the panel logo |
| `Periodos` | `periods()` | Periods of your own (a school year, a fiscal year) | None beyond the built-in ones |
| `RegraDeAprovacao` | `approvalRule()` | The "pass rate" measure | None (the measure is not offered) |

```php
ReportsPlugin::make()
    ->tenant(App\Reports\CurrentTeam::class)
    ->documentHeader(App\Reports\CompanyLetterhead::class);

// or in config/reports.php
'ligadores' => [
    'Empresa' => App\Reports\CurrentTeam::class,
    'CabecalhoDosDocumentos' => App\Reports\CompanyLetterhead::class,
],
```

## Permissions

| Permission (default name) | Grants |
|---|---|
| `View:CentroDeRelatorios` | Open the report centre |
| `Gerir:Relatorio` | Manage other users' reports |
| `View:DefinicoesDosRelatorios` | Open the report settings |
| Role `super_admin` | Sees and manages everything |

Declared sources ask for their own permission (`permissao()`); automatic sources follow the resource's `canViewAny()`. All names can be changed with `permissions()` and `superAdminRole()` on the plugin, or in `reports.permissoes`, so they fit Filament Shield or any naming you already use.

## Configuration

The published `config/reports.php` also holds these keys. Each one has a plugin method that overrides it (see [Configuring the plugin](#configuring-the-plugin)):

| Key | Plugin method | Default | Purpose |
|---|---|---|---|
| `empresa_unica` | `singleTenantId()` | a fixed UUID | Tenant id when the project has a single company |
| `utilizador` | `userModel()` | the auth model | User model for authors and recipients |
| `fuso` | `timezone()` | `app.timezone` | Time zone of report dates |
| `disco`, `pasta` | `exportsDisk()`, `exportsFolder()` | default disk, `reports` | Where exports are stored |
| `textos.empresa` | `tenantLabel()` | `empresa` | The word for "company" in the interface (a school, a shop) |
| `corridas_guardadas` | `keepRuns()` | `30` | Export runs kept per report |
| `linhas_por_bloco` | `rowsPerBlock()` | `50` | Row ceiling a table block shows at once |
| `linhas_no_pdf` | `pdfRows()` | `250` | Row ceiling of each table in the PDF; the Excel keeps every row |
| `letra_dos_graficos` | `chartFont()` | dompdf's | TrueType font for charts in PDF |
| `cabecalho.nome`, `cabecalho.subtitulo` | `companyName()`, `companySubtitle()` | `null` | Header name and subtitle when the company saves none |
| `cabecalho.logotipo` | `companyLogo()` | `null` (the panel logo) | Header logo; `false` for none |
| `cabecalho.no_ecra` | `headerSettings()` | `true` | Show the header section on the settings screen |

## Customization

Every page and the resource can be replaced by a subclass of your own:

```php
ReportsPlugin::make()
    ->centerPage(App\Filament\Pages\MyReportCentre::class)
    ->wizardPage(App\Filament\Pages\MyReportWizard::class)
    ->reportPage(App\Filament\Pages\MyReportPage::class)
    ->settingsPage(App\Filament\Pages\MyReportSettings::class)
    ->resource(App\Filament\Resources\MyReportResource::class);
```

The subclass keeps the route and the Shield permission of the page it replaces. The Portuguese names of these methods from 1.0 (`centro()`, `assistente()`, `ver()`, `definicoes()`, `recurso()`) still work and are deprecated; they will be removed in 2.0.

## Localization

The interface is currently in Portuguese only. Extracting the strings into translation catalogs (English first) is on the roadmap; pull requests are welcome.

## Testing

The suite runs on PostgreSQL, in a database of its own (`reports_plugin_test`, or `REPORTS_TEST_DB`):

```bash
createdb reports_plugin_test
composer test
```

To run it on SQL Server, set `REPORTS_TEST_DRIVER=sqlsrv`.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Issues and pull requests are welcome. Please run `composer lint` and `composer test` before submitting a PR.

## Security Vulnerabilities

Please do not use the issue tracker for a security problem. Report it through
[a private advisory](https://github.com/anselmocossa/filament-reports/security/advisories/new)
or by e-mail to anselmokossa.apk@gmail.com. [SECURITY.md](SECURITY.md) says what is in scope,
what to include and what to expect.

## Credits

- [Anselmo Cossa](https://github.com/anselmocossa)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
