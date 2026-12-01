# Filament Relatórios

[![Latest Version on Packagist](https://img.shields.io/packagist/v/anselmocossa/filament-relatorios.svg?style=flat-square)](https://packagist.org/packages/anselmocossa/filament-relatorios)
[![Total Downloads](https://img.shields.io/packagist/dt/anselmocossa/filament-relatorios.svg?style=flat-square)](https://packagist.org/packages/anselmocossa/filament-relatorios)
[![License](https://img.shields.io/packagist/l/anselmocossa/filament-relatorios.svg?style=flat-square)](LICENSE.md)

A report centre for Filament panels. Your users build their own reports in a step-by-step wizard (tables, charts, numbers and text blocks), open them in the panel, export them to PDF and Excel, and schedule them by e-mail. Every resource in your panel can be a data source with no code at all, and you can declare richer sources by hand when you need them.

It started as the report centre of a school management product and runs in production there.

> **Interface language:** the user interface is in Portuguese (Mozambique and Portugal). The code, configuration and this guide are documented in English. Translation catalogs are planned; see [Localization](#localization).

## Screenshots

![Report centre](art/report-center.png)
*The report centre: every report the user can see, with its data sources, type, audience, author and actions.*

![Choosing the data source](art/wizard-sources.png)
*The wizard's source picker. "Fontes da casa" are the sources you declare; below them, every panel resource grouped like the navigation menu (Blog, HR, Shop...), with its column count. Tick fields to add columns.*

![Wizard preview](art/wizard-preview.png)
*The preview step runs the real query before the report is published.*

![A chart report](art/report.png)
*A published chart, built on the automatic "Expenses" source with no code.*

![Dark mode](art/report-dark.png)
*The same report in dark mode.*

![A dashboard with several blocks](art/dashboard.png)
*A dashboard ("Painel") mixing number, line, donut and bar blocks, and a declared source with an automatic one.*

![Report settings](art/settings.png)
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
- **Schedules**: send a report by e-mail daily, weekly or monthly, as PDF or Excel.
- **Audiences**: private, the whole organisation (anyone with access to the data used), or chosen roles.
- **Single or multi-tenant**: works with one company or many; every query is scoped to the tenant explicitly.
- **Databases**: PostgreSQL, SQL Server and SQLite.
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
composer require anselmocossa/filament-relatorios
```

Publish the config file and the migrations, then migrate:

```bash
php artisan vendor:publish --tag="relatorios-config"
php artisan vendor:publish --tag="relatorios-migrations"
php artisan migrate
```

The migrations are only published, never loaded automatically, so a project that already has the tables is not migrated twice.

Register the plugin in your panel provider:

```php
use Filament\Relatorios\RelatoriosPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(RelatoriosPlugin::make());
}
```

The report centre is now at `/relatorios` in that panel.

### Scheduler and queue

Add the two commands to your scheduler, for example in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('relatorios:correr-agendamentos')->everyFiveMinutes();
Schedule::command('relatorios:podar-corridas')->daily();
```

`relatorios:correr-agendamentos` sends the scheduled reports that are due. `relatorios:podar-corridas` deletes old export runs, keeping the last `corridas_guardadas` per report. Exports run as queued jobs, so keep a worker running (`php artisan queue:work`).

## Data sources

### Automatic sources

Out of the box, every resource in the panel with a list page is a source:

- the columns its table shows become categories (text, boolean, enum, `belongsTo` relation), measures (sum, average, minimum and maximum), dates (by day, week, month and year) and drill-down columns, with the labels of the screen;
- there is always a count;
- the query is the resource's `getEloquentQuery()`, and with tenants it is filtered by the requested tenant;
- only users who pass the resource's `canViewAny()` see the source.

Columns computed only on screen, `$hidden` attributes, JSON and binary columns are left out, and so are resources that come from other packages unless you list them in `modelos.incluir`. A declared source that also implements `Filament\Relatorios\Motor\TemModelo` and returns the same model replaces the automatic one.

You set the ceiling in `config/relatorios.php`:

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

When you want named measures, relations, custom labels or filters, implement `Filament\Relatorios\Motor\DefinicaoDeDominio` and register the class in `config/relatorios.php`:

```php
'dominios' => [
    App\Filament\Relatorios\OrdersSource::class,
],
```

A source for the shop orders of the Filament demo:

```php
namespace App\Filament\Relatorios;

use App\Models\Shop\Order;
use Filament\QueryBuilder\Constraints\NumberConstraint;
use Filament\Relatorios\Motor\DefinicaoDeDominio;
use Filament\Relatorios\Motor\DTO\ColunaDeData;
use Filament\Relatorios\Motor\DTO\DimensaoDeRelatorio;
use Filament\Relatorios\Motor\DTO\MetricaDeRelatorio;
use Filament\Relatorios\Sql\Dialecto;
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

Use `Filament\Relatorios\Sql\Dialecto::truncarData()` for date grouping: it writes the right SQL for PostgreSQL, SQL Server and SQLite.

## Bindings

Everything the centre asks your project goes through a binding in `Filament\Relatorios\Ligadores`. Each has a default; to replace one, point its key in `relatorios.ligadores` to your class.

| Binding | What it answers | Default |
|---|---|---|
| `Empresa` | Current tenant, tenant scoping and filling | A single company (`EmpresaUnica`) |
| `Modulos` | Whether a source's module is on | Every module on |
| `Ficheiros` | Disk and folder for exported files | `relatorios.disco`, one folder per tenant |
| `CabecalhoDosDocumentos` | Name, subtitle and logo on PDF and Excel | The application name |
| `Periodos` | Periods of your own (a school year, a fiscal year) | None beyond the built-in ones |
| `RegraDeAprovacao` | The "pass rate" measure | None (the measure is not offered) |

```php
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

Declared sources ask for their own permission (`permissao()`); automatic sources follow the resource's `canViewAny()`. All names can be changed in `relatorios.permissoes`, so they fit Filament Shield or any naming you already use.

## Configuration

The published `config/relatorios.php` also holds:

| Key | Default | Purpose |
|---|---|---|
| `empresa_unica` | a fixed UUID | Tenant id when the project has a single company |
| `utilizador` | the auth model | User model for authors and recipients |
| `fuso` | `app.timezone` | Time zone of report dates |
| `disco`, `pasta` | default disk, `relatorios` | Where exports are stored |
| `textos.empresa` | `empresa` | The word for "company" in the interface (a school, a shop) |
| `corridas_guardadas` | `30` | Export runs kept per report |
| `linhas_por_bloco` | `50` | Row ceiling a table block shows at once |
| `letra_dos_graficos` | dompdf's | TrueType font for charts in PDF |

## Customization

Every page and the resource can be replaced by a subclass of your own:

```php
RelatoriosPlugin::make()
    ->centro(App\Filament\Pages\MyReportCentre::class)
    ->assistente(App\Filament\Pages\MyReportWizard::class)
    ->ver(App\Filament\Pages\MyReportPage::class)
    ->definicoes(App\Filament\Pages\MyReportSettings::class)
    ->recurso(App\Filament\Resources\MyReportResource::class);
```

## Localization

The interface is currently in Portuguese only. Extracting the strings into translation catalogs (English first) is on the roadmap; pull requests are welcome.

## Testing

The suite runs on PostgreSQL, in a database of its own (`relatorios_plugin_test`, or `RELATORIOS_TEST_DB`):

```bash
createdb relatorios_plugin_test
composer test
```

To run it on SQL Server, set `RELATORIOS_TEST_DRIVER=sqlsrv`.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Issues and pull requests are welcome. Please run `composer lint` and `composer test` before submitting a PR.

## Security Vulnerabilities

Please do not use the issue tracker for a security problem. Report it through
[a private advisory](https://github.com/anselmocossa/filament-relatorios/security/advisories/new)
or by e-mail to anselmokossa.apk@gmail.com. [SECURITY.md](SECURITY.md) says what is in scope,
what to include and what to expect.

## Credits

- [Anselmo Cossa](https://github.com/anselmocossa)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
