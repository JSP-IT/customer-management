# Instructions for developers and AI agents

Customer Management keeps a company's customers, their contacts and the history with them: Laravel 13 (PHP 8.4+) with
Blade and Tailwind CSS, on SQLite or PostgreSQL. It is one of the Business Suite apps.

## Build and test

```bash
composer install && npm ci
vendor/bin/pint --test
vendor/bin/phpstan analyse
vendor/bin/phpunit
npm run build
composer audit && npm audit
php scripts/check-licenses.php
```

Setup and the rest of the guidelines: [CONTRIBUTING.md](../CONTRIBUTING.md). CI also runs the tests on PostgreSQL and
starts the Docker image.

## Lasting rules

- **Works alone**: the main work is done with the app's own accounts, without the suite or any other service.
- **Operating modes**: standalone, server, isolated and suite-integrated. Do not add an offline or browser-only mode, a
  PWA, a command-line tool or a synchronization without a decision by the maintainers.
- **One gate for outbound connections**: `app/Providers/IsolatedModeServiceProvider.php`. Use only Laravel's `Http`
  client, which it covers. A test refuses `curl`, sockets and other ways out.
- **Isolated mode**: `ISOLATED_MODE=true` wins over every other setting (`App\Support\IsolatedMode`), and the app still
  works: `tests/Feature/IsolatedModeTest.php`. A new outbound setting goes into its list of ignored settings.
- **Data**: the app owns the customers, their contacts, notes, categories and tags. No shared database, no two-way
  synchronization. Quotations, contracts, projects and invoices belong to their own apps: they are shown, never stored.
- **Ids are for good**: other apps refer to `customer:<id>`. An id is never given to another customer, and the id of a
  merged customer leads to the remaining one (`App\Customers\Merge`, the directory's `mergedFrom`).
- **A person decides**: nothing is merged, overwritten or deleted automatically. An import shows a preview first, and
  completing a customer fills only what is empty.
- **Personal data**: the audit log (`AuditEvent`) has the names of the changed fields and never their contents, and rows
  are only added. A permanent deletion leaves no detail of the customer behind. See
  [docs/personal-data.md](../docs/personal-data.md) and keep it right.
- **Example data** (`demo`) is never compared or merged with the organisation's own.
- **Other apps** are called with the signed-in person's own access token, never a shared one, at most 5 seconds, and the
  failure of one never hides the others.
- **Integrations are optional**, off without their setting, and never advertised before they exist.
- **No** telemetry, external services, CDNs or web fonts. The Content Security Policy blocks inline styles and scripts, and
  pages work without JavaScript.
- **Settings** are read from the environment only in `config/`, because the configuration is cached at start.
- **Texts** in English and Finnish, always both: `lang/en` and `lang/fi`.
- **Accessibility**: labels, keyboard use, never colour alone. Check the light and dark themes and a phone's width.
- **Released migrations** are never changed. SQLite and PostgreSQL both work.

## In the same change

- Tests for the changed behaviour, and a line under *Unreleased* in [CHANGELOG.md](../CHANGELOG.md).
- When a mode, a setting or an integration changes: the README sections *Operating Modes and Deployment Options* and
  *Integrations with other JSP-IT applications*, `compose.yaml` and `.env.example`, and the suite's registry
  (`internal/modules` in [jsp-business-suite](https://github.com/JSP-IT/jsp-business-suite)).
- Commit messages are plain English sentences, with no `Co-authored-by` or AI attribution lines.

## Rules of the whole suite

- [New app checklist](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/new-app-checklist.md)
- [Operating modes](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/operating-modes.md)
- [Data ownership](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/data-ownership.md)
- [Integration contract](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/integration.md)
