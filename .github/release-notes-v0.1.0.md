First release of Customer Management, a self-hosted customer register for small and medium-sized businesses: organisations and people as customers, their contacts, billing details and the history with them in one place. In Finnish and English.

## Highlights

- **Customers and contacts** with a business ID, customer number, addresses, payment term, categories, tags and notes, and a history of calls, meetings and visits.
- **Import with a preview** from any CSV file, or from Quotation Calculator, Contract Reminder and Timesheet. Customers that look alike are marked, you choose what is done with each, and a comparison shows what came in. Nothing changes in the source.
- **Duplicates** side by side, and a merge that you confirm. The old customer's id keeps leading to the right one.
- **Personal data in mind**: an audit log without the customers' details, permanent deletion with a clear confirmation, and a page that tells what is held.
- **Viewer, editor and administrator roles**, CSV export that is safe to open in a spreadsheet, and optional single sign-on (OpenID Connect).
- **Self-hosted**: a Docker image and Compose setup with SQLite, PostgreSQL supported. No external services or telemetry, and an isolated mode without any outbound connections.
- **Integrations**: the interfaces of Business Suite, such as the customer directory for the other apps.

## Good to know

- Every user sees every customer.
- Business Suite installs the application from version 0.20.0 on. The other apps give their records for the customer's page from the versions of that suite on.

## Getting started

```bash
git clone --branch v0.1.0 https://github.com/JSP-IT/customer-management.git
cd customer-management
docker compose up -d
```

Open http://localhost:8080 and create the administrator account. Add `SEED_DEMO_DATA=true` to try it with made-up customers (sign in as `admin@example.com` / `demo-password`). See the [README](https://github.com/JSP-IT/customer-management/blob/v0.1.0/README.md) for configuration, imports, single sign-on and backups.

## Downloads

The container image is `ghcr.io/jsp-it/customer-management:0.1.0` (or `:0.1`), for `linux/amd64` and `linux/arm64`. `customer-management-v0.1.0.tar.gz` and `.zip` have the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/customer-management/blob/main/CHANGELOG.md) for details.
