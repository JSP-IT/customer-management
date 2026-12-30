# Contributing

Thank you for helping to improve Customer Management. Bug reports, translations, documentation and code are all
welcome.

## Reporting issues

- Search the existing issues first.
- For bugs, describe what you did, what you expected and what happened, and include the version, browser, database
  and how you run the application (Docker or not). For problems with an import, include the heading row and a made-up
  row that shows the problem. Never attach a file with real customers.
- Report security problems privately as described in [SECURITY.md](SECURITY.md), not in public issues.

## Development setup

Requirements: PHP 8.4 or 8.5 with `intl` and `pdo_sqlite`, Composer and Node.js 24.

```bash
composer install && npm ci
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
php artisan serve        # http://localhost:8000
npm run dev              # assets with hot reload
```

## Before you open a pull request

```bash
vendor/bin/pint --test
vendor/bin/phpstan analyse
vendor/bin/phpunit
npm run build
composer audit && npm audit
php scripts/check-licenses.php
```

CI runs the same checks, the tests on PHP 8.4 and 8.5 with SQLite and on PostgreSQL, and a Docker build and smoke
test.

## Guidelines

The lasting rules of the app, for AI agents too, are in [.github/copilot-instructions.md](.github/copilot-instructions.md);
[AGENTS.md](AGENTS.md) points there.

- **Small, focused pull requests** with a clear description of the change and why it is needed.
- **A person decides:** nothing is merged, overwritten or deleted automatically, and the ids of customers are never used
  again: other applications refer to them.
- **Personal data:** a new detail about people goes into [docs/personal-data.md](docs/personal-data.md), and never into the
  audit log or the server's log.
- **File formats:** update [docs/import-and-export.md](docs/import-and-export.md) in the same pull request. Every file that
  is read has a greatest size, number of rows and length of texts.
- **Tests:** add or update tests with every behaviour change: pages, permissions of each role, imports and the suite
  endpoints. Use only made-up customers.
- **Permissions:** check them on the server with the `admin` and `edit` gates.
- **Database changes:** add a new migration; never edit a released one. Keep SQLite and PostgreSQL working.
- **Translations:** every user-visible text goes into both `lang/en` and `lang/fi` (a test checks that the keys and
  placeholders match and that every key used in the code exists). Format dates with `App\Support\Format`.
- **Front end:** no inline scripts or styles (the Content Security Policy blocks them), no external resources, and
  pages must work without JavaScript. Keep colour paired with text or a symbol, label every form field and keep
  everything usable with the keyboard.
- **Dependencies:** only with a licence on the allowed list in `scripts/check-licenses.php`; add a line to
  [docs/dependency-licenses.md](docs/dependency-licenses.md) for a new direct dependency.
- **Commits:** write clear messages in English in the imperative mood ("Add …", "Fix …").

## Licence

By contributing you agree that your contributions are licensed under the [MIT licence](LICENSE).
