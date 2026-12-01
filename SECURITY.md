# Security Policy

## Supported versions

| Version | Supported |
| ------- | --------- |
| 0.2.x   | Yes, fixes and security advisories |
| < 0.2   | No |

Fixes land on the latest minor release. Please upgrade before reporting something you found on an older version.

## Reporting a vulnerability

Please do not open a public issue, discussion or pull request for a security problem.

Report it in one of two ways:

1. **GitHub private vulnerability reporting (preferred):** open
   [a draft advisory](https://github.com/anselmocossa/filament-relatorios/security/advisories/new).
   Only the maintainer sees it, the fix is prepared in a private fork, and you are credited on the published advisory.
2. **E-mail:** anselmokossa.apk@gmail.com, with `[filament-relatorios]` in the subject.

Please include:

- the package version, plus the Filament, Laravel, PHP and database versions;
- what an attacker gains (reads rows of another tenant, sees a report or a source they may not see, reads a hidden column, runs SQL they should not);
- the shortest steps that reproduce it, or a small proof of concept;
- the configuration that matters: single or multi-tenant, which bindings you replaced, whether automatic sources are on, and the `fonte_automatica` settings.

### What to expect

- **First reply:** within 5 working days.
- **Assessment and severity:** within 10 working days of that reply.
- **Fix:** a patch release for a confirmed high or critical issue as soon as it is ready, lower severities on the next minor release.
- **Credit:** your name on the advisory and in the changelog, unless you prefer to stay anonymous.

If you get no reply within 10 working days, please send the e-mail again; it is a single maintainer, not a team.

## Scope

This package lets panel users build reports over your data and export or e-mail them. The boundary is which rows, columns and reports each user may see, and which tenant they belong to.

**In scope:**

- Rows of one tenant reaching a user of another tenant, in a report, a preview, a drill-down, an export or a scheduled e-mail.
- A report, a source or a drill-down visible to a user that the report's audience (private, organisation, roles), the source's permission or the resource's `canViewAny()` should have hidden.
- A column listed in `colunas_escondidas`, a `$hidden` attribute, or a column turned off in the report settings, reaching a report, an export or an e-mail.
- SQL injection through report filters, computed-column formulas, sort keys, date periods or any other value the wizard stores.
- A user reading, editing, running or deleting another user's report, run or schedule without the `Gerir:Relatorio` permission.
- Exported files (PDF, Excel) readable or downloadable by a user who cannot see the report, or stored outside the configured disk and folder.
- Stored XSS through report names, descriptions, block titles, text blocks or column labels.
- Scheduled e-mails sent to recipients the report's author could not choose, or containing data the recipients cannot see.

**Out of scope:**

- Layout, chart colours, labels, wording or translations.
- An administrator with the settings permission turning on a screen or a column they are entitled to expose. That is the role working as intended.
- A declared source (`DefinicaoDeDominio`) whose `consultaBase()` you wrote without scoping it to the tenant. The package passes the tenant id; scoping your own query is your code's job.
- Findings against an unsupported version, or that depend on a deliberately insecure configuration of the host application.
- Vulnerabilities in Filament, Laravel, dompdf, Laravel Excel or spatie/laravel-permission themselves. Please report those upstream.

## Hardening in your own panel

Not vulnerabilities, but worth checking in production:

- Scope every declared source's `consultaBase()` to the tenant it receives, and give it a real `permissao()`.
- Review `colunas_escondidas` for personal or financial fields (tax numbers, salaries, tokens) before turning automatic sources on, and use `modelos.excluir` for screens that should never be a source.
- Make sure each resource's `canViewAny()` and `getEloquentQuery()` express who may see what, since automatic sources follow them.
- Store exports on a private disk, not on a public one.
- Keep the `relatorios:podar-corridas` command scheduled, so old exports do not pile up.
