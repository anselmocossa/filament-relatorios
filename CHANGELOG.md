# Changelog

All notable changes to `filament-relatorios` are documented in this file, in the
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) format. The project follows
[Semantic Versioning](https://semver.org/).

## [0.2.1] - 2026-12-01

First public release on Packagist and GitHub.

### Added
- MIT license, security policy (`SECURITY.md`) and an English README with installation,
  data sources, bindings, permissions and configuration.
- Screenshots taken on the Filament demo, in the `art` folder.
- `.gitattributes`, so the Composer package ships without tests and screenshots.

### Fixed
- In the wizard, choosing "Gráfico" or "Tabela" as the report type left the block's
  "Categoria" field disabled and filled the browser console with Livewire "Entangle Error"
  messages. The block was set without its child fields; it is now filled the same way as
  "Adicionar bloco".
- In the report centre, a long name or description pushed the row actions ("Abrir",
  "Editar") out of the panel. The name column now wraps.

## [0.2.0] - 2026-12-01

Automatic sources: the panel's own screens become report sources, with no code.

### Added
- Every panel resource with a list page is a source (`auto:` plus the resource slug), with the
  columns its table shows: dates (day, week, month and year), measures (sum, average, minimum and
  maximum), categories (text, boolean, enum, `belongsTo` relation) and drill-down columns. There
  is always a count. Only users who can open the screen see the source (the resource's
  `canViewAny()`).
- Left out: columns computed on screen, `$hidden` attributes, JSON and binary columns, resources
  from other packages (unless listed in `incluir`) and screens whose table cannot be built (the
  reason goes to the log).
- A declared source wins over the automatic source of the same model (optional `TemModelo`
  contract).
- Tenant isolation: with tenants and a table that has `tenant_id`, the query and the relation
  labels are filtered by the requested tenant explicitly.
- `fonte_automatica` config: on or off, `modelos.incluir` and `modelos.excluir`,
  `colunas_escondidas` (for every model and per model). It is the ceiling: an administrator can
  never go past it.
- "Definições dos relatórios" screen (button in the centre, `View:DefinicoesDosRelatorios`
  permission): per tenant, turn everything on or off, choose the screens that take part and the
  hidden columns, in menu order.
- The wizard's source step groups the sources: "Fontes da casa" first, then the menu groups, with
  the column count.
- A report whose source was turned off stays in the list with a warning, without Open, Edit or
  Duplicate; its schedules do not run, record the reason and resume when the source comes back.
- `definicoes_de_relatorios` migration; `blocos_relatorio.dominio` grows to 80 characters.
- SQL Server: the label subquery of a relation uses `TOP 1` (`Dialecto::umValor`) and the
  average of integers is no longer truncated (`Dialecto::media`). Covered by unit tests.
- The test suite also runs on SQL Server with `RELATORIOS_TEST_DRIVER=sqlsrv`.

### Changed
- Filament 5 only (`filament/filament: ^5.0`): the settings screen uses Filament 5 components.

### Fixed
- The wizard's "Coluna de data por tipo de dados" section was empty when no source had more than
  one date column.

## [0.1.1] - 2026-12-01

Tried on a second project (the Filament demo: SQLite, Filament 5.6, Laravel 12).

### Added
- `Dialecto::truncarData()` also on SQLite (day, week starting on Monday, month and year).

### Fixed
- The wizard returned a 500 error on Filament 5.6: `maxRules()` and `maxNestingDepth()` of the
  filters only exist in newer versions. They now go through `Compat\ArvoreDeRegras`, and the
  engine still rejects rule trees above the same limits.
- A table on a simple source (a single category) lost its category on save: the preview showed
  it and the report came out with a single row. Removing the category column now removes it.
- On the report page, after two exports in a row, the runs table showed twice, the schedules
  disappeared and the Export button stopped opening: the embedded tables now have their own keys.
- The wizard's examples came from the school product ("Alunos por sexo", "capacidade - turmas"):
  they now use the fields of the chosen source.

## [0.1.0] - 2026-12-01

### Added
- The report centre of the school product becomes a package: centre, wizard, report page,
  saved-reports resource, widgets, query engine, PDF and Excel export, e-mail schedules and
  pruning of old runs.
- Bindings for what changes between projects (tenant, modules, files, document header,
  periods, approval rule), each with a default that works without configuration.
- `Dialecto::truncarData()` to group dates on PostgreSQL and SQL Server.
- A publishable, portable migration with the five tables.
- Works with Laravel Excel 3.1 and 4.

### Fixed
- The exported Excel went to the default disk instead of the exports disk.
- The "Aprovação" measure was offered without a rule to compute it.
- The rank ("Lugar") of tables had no switch in the wizard: it is now a "Lugar" section with
  "Mostrar o lugar", the measure and the group where it restarts (the rank column comes first).
- Years and other categories came out with a thousands separator ("2 026"): a category is shown
  as it comes.
- A long description filled the centre's list: it is cut at 80 characters and shown in full in
  the tooltip.
- The column manager of the wizard's preview tables filled the console with "column is not
  defined": in the preview the columns are chosen in the form and the table has no manager; the
  saved report keeps it.

[0.2.1]: https://github.com/anselmocossa/filament-relatorios/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/anselmocossa/filament-relatorios/compare/v0.1.1...v0.2.0
[0.1.1]: https://github.com/anselmocossa/filament-relatorios/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/anselmocossa/filament-relatorios/releases/tag/v0.1.0
