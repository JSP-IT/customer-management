# Customer Management

[![CI](https://github.com/JSP-IT/customer-management/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/JSP-IT/customer-management/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/JSP-IT/customer-management)](https://github.com/JSP-IT/customer-management/releases)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777bb4)
![Laravel 13](https://img.shields.io/badge/Laravel-13-ff2d20)
![SQLite or PostgreSQL](https://img.shields.io/badge/SQLite%20or%20PostgreSQL-003b57)

> **Made for [Business Suite](https://github.com/JSP-IT/jsp-business-suite)**: JSP-IT business apps as one self-hosted suite, with single sign-on, a shared dashboard and one Docker Compose setup. Customer Management also works on its own, as described below. The suite does not install it yet; it will be added in a coming version of the suite.

A self-hosted **customer register** for small and medium-sized businesses: organisations and people as customers, their
contacts, addresses, billing details and the history with them in one place. Bring the customers from a CSV file or from
the other JSP-IT apps with a preview, find the duplicates and merge them safely. Finnish and English. In Finnish the app is
called *Asiakkuudenhallinta*.

Runs on your own server with SQLite (or PostgreSQL). No paid services, external APIs or telemetry.

By JSP-IT Solutions.

![Dashboard with the number of customers, what has happened lately and possible duplicates](docs/screenshots/dashboard.png)

> **Status: v0.1.0**, the first version. See the [changelog](CHANGELOG.md).

## Contents

- [Features](#features)
- [Screenshots](#screenshots)
- [Quick start](#quick-start)
- [Usage](#usage)
- [Operating Modes and Deployment Options](#operating-modes-and-deployment-options)
- [Integrations with other JSP-IT applications](#integrations-with-other-jsp-it-applications)
- [Configuration](#configuration)
- [Roles and permissions](#roles-and-permissions)
- [Personal data](#personal-data)
- [Single sign-on and Business Suite](#single-sign-on-and-business-suite)
- [Architecture](#architecture)
- [Security](#security)
- [Backup and restore](#backup-and-restore)
- [Development](#development)
- [License](#license)

## Features

- **Customers**: organisations and private people with a business ID, customer number, email, phone, website, address,
  billing address, billing email and payment term. The check digit of a Finnish business ID is checked, but only as a
  warning, as customers can be foreign.
- **Contacts**: as many as you need for each customer, one of them the main contact.
- **What has happened**: notes, calls, emails, meetings and visits with a date and who wrote them down.
- **Categories and tags**, **search** (name, business ID, number, email, phone and contacts) and filters. Customers you do not
  serve now are **archived**, not deleted.
- **Import with a preview**: any CSV file, with a choice of what each column is, or the customers of Quotation Calculator,
  Contract Reminder and Timesheet. Nothing is added before you confirm, customers that look like one you have are marked, and a
  comparison afterwards shows what came in. Nothing changes in the source.
- **Duplicates**: customers with the same business ID, customer number, email address or name are shown side by side. You choose
  what to keep and confirm the **merge**. The old customer's id keeps leading to the right one, so links in other apps go on
  working. Nothing is ever merged by itself.
- **CSV export** of the filtered list, safe to open in a spreadsheet, and a small file of names and ids for apps without a
  server.
- **References** to the same customer in other systems, such as your accounting.
- **Audit log**: who did what and when, without the customers' details.
- **Permanent deletion** by an administrator with a clear confirmation, for example when a person asks for it.
- **Users and roles**: viewer, editor and administrator.
- **Single sign-on** (optional) with Keycloak, Microsoft Entra ID or any other OpenID Connect provider, and in Business Suite
  the customers for the other apps, their records on the customer's page, and figures for the dashboard.
- **Isolated mode** for closed networks: one setting stops every outbound connection.
- **Dark theme** by the device's setting, and pages that work on a phone, with a keyboard and without JavaScript.

## Screenshots

| | |
| --- | --- |
| ![Customer list with search and filters](docs/screenshots/customers.png) | ![A customer's page with details, contacts, notes and history](docs/screenshots/customer.png) |
| **Customers**: search and filters | **Customer**: details, contacts, notes and history |
| ![Preview of an import with choices for each customer](docs/screenshots/import-preview.png) | ![Comparison of an import with its source](docs/screenshots/import-result.png) |
| **Import**: choose what is done with each | **Afterwards**: what came in |
| ![Two entries of the same customer side by side](docs/screenshots/merge.png) | ![Form of a customer](docs/screenshots/customer-form.png) |
| **Merge**: choose what is kept | **New customer** |
| ![Choosing what the columns of a CSV file are](docs/screenshots/import-columns.png) | ![Audit log](docs/screenshots/audit.png) |
| **CSV file**: what each column is | **Audit log** |
| ![A customer's page in the dark theme](docs/screenshots/customer-dark.png) | ![A customer's page on a phone](docs/screenshots/customer-phone.png) |
| **Dark theme** | **On a phone** |
| ![Choosing the customers for a project reference file](docs/screenshots/project-references.png) | |
| **Project reference file**: customers for an app without a server | |

<details>
<summary>Kuvat suomeksi (in Finnish)</summary>

| | |
| --- | --- |
| ![Yleiskatsaus: asiakkaiden määrä, viimeisimmät merkinnät ja mahdolliset kaksoiskappaleet](docs/screenshots/fi/dashboard.png) | ![Asiakasluettelo, haku ja rajaukset](docs/screenshots/fi/customers.png) |
| **Yleiskatsaus** | **Asiakkaat** |
| ![Asiakkaan sivu: tiedot, yhteyshenkilöt, merkinnät ja historia](docs/screenshots/fi/customer.png) | ![Tuonnin esikatselu, jossa valitaan, mitä kullekin asiakkaalle tehdään](docs/screenshots/fi/import-preview.png) |
| **Asiakas** | **Tuonti** |
| ![Tuonnin tulos verrattuna lähteeseen](docs/screenshots/fi/import-result.png) | ![Saman asiakkaan kaksi merkintää rinnakkain](docs/screenshots/fi/merge.png) |
| **Tuonnin jälkeen** | **Yhdistäminen** |
| ![Asiakkaan lomake](docs/screenshots/fi/customer-form.png) | ![CSV-tiedoston sarakkeiden valinta](docs/screenshots/fi/import-columns.png) |
| **Uusi asiakas** | **CSV-tiedosto** |
| ![Projektiviitetiedoston asiakkaiden valinta](docs/screenshots/fi/project-references.png) | ![Tapahtumaloki](docs/screenshots/fi/audit.png) |
| **Projektiviitetiedosto** | **Tapahtumaloki** |
| ![Asiakkaan sivu tummalla teemalla](docs/screenshots/fi/customer-dark.png) | ![Asiakkaan sivu puhelimella](docs/screenshots/fi/customer-phone.png) |
| **Tumma teema** | **Puhelimella** |

</details>

The customers in the pictures are made up.

## Quick start

### Docker (recommended)

Requirements: Docker with Compose.

```bash
git clone https://github.com/JSP-IT/customer-management.git
cd customer-management
docker compose up -d
```

Open <http://localhost:8080> and create the administrator account on the first visit. The database and the generated
application key are kept in the `data` volume.

Settings are environment variables, for example in a `.env` file next to `compose.yaml` (see [Configuration](#configuration)):

```dotenv
APP_URL=https://customers.example.com
SESSION_SECURE_COOKIE=true
TRUSTED_PROXIES=192.0.2.10
```

Use another host port with `HTTP_PORT=8090 docker compose up -d`. Put the application behind a reverse proxy that
terminates HTTPS when it is reachable from other machines, and set `TRUSTED_PROXIES` to the proxy's address.

Ready-made images for `linux/amd64` and `linux/arm64` are published with each release as
`ghcr.io/jsp-it/customer-management:<version>`.

### Sample data

To try the application with made-up customers:

```bash
SEED_DEMO_DATA=true docker compose up -d
```

This adds three users, a dozen customers with contacts and notes, and one pair of duplicates to merge, in the language of
`APP_LOCALE` (Finnish by default). Sign in with:

| Email | Role | Password |
| --- | --- | --- |
| `admin@example.com` | Administrator | `demo-password` |
| `editor@example.com` | Editor | `demo-password` |
| `viewer@example.com` | Viewer | `demo-password` |

It is added only when there are no customers. Do not use it in production. To start over, run `docker compose down -v`, which
**deletes all data**.

### From a release

Requirements: PHP 8.4 or 8.5 with the `intl`, `pdo_sqlite` (or `pdo_pgsql`) and `mbstring` extensions, and a web server that
runs PHP (Apache, nginx with PHP-FPM, Caddy).

1. Download `customer-management-v<version>.tar.gz` (or `.zip`) from the
   [releases](https://github.com/JSP-IT/customer-management/releases) and check it against `SHA256SUMS`. The archive has the
   PHP dependencies and the built assets.
2. Extract it and prepare the application:

   ```bash
   cp .env.example .env            # then edit APP_URL, APP_ENV=production and APP_DEBUG=false
   php artisan key:generate
   touch database/database.sqlite
   php artisan migrate --force
   php artisan optimize
   ```

3. Point the web server's document root to the `public` folder. The web server user needs write access to `storage`,
   `bootstrap/cache`, and the database file and its folder.
4. For importing files, allow uploads of 8 MB in PHP (`upload_max_filesize` and `post_max_size`).

### From source

Requirements: PHP 8.4+, Composer and Node.js 24.

```bash
composer install
npm ci && npm run build
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed         # --seed adds the sample data
php artisan serve                  # http://localhost:8000
```

## Usage

1. **Settings**, **Categories** and **Users** (administrator): the organisation's name, categories such as housing companies or
   households, and the people who use the application.
2. **Import** the customers you have. [Files: import and export](docs/import-and-export.md) tells what is read and how much.
   Make the categories first: an import uses those that are there.
3. **Customers → New customer**, or open a customer and **edit** it. Add the contacts, and write down calls and meetings on the
   customer's page.
4. **Duplicates** lists customers that look alike. Compare them, choose which one stays and what is kept from each, and confirm.
   If they are different customers, say so, and the pair is not shown again. A merge cannot be undone, but the old details stay
   on the page of the remaining customer.
5. **Archive** a customer you do not serve any more. Search with the status *Archived* to find it.
6. **Export as CSV** for a mailing or a report: the file has the customers of the search.

## Operating Modes and Deployment Options

Customer Management works on its own, without Business Suite or any other service: one server with its own database and
accounts, and a browser for everyone. That is the default.

| Mode | Support | In this app |
| --- | --- | --- |
| Standalone | Supported | The default: accounts and passwords of its own, and an SQLite database on the same server. |
| Server | Supported | Always a server: Docker Compose, the ready-made image, or a web server with PHP. PostgreSQL if you want it. |
| Local | Not supported | The customers are shared and stay on the server, never only in one browser. For one person, run the server on your own computer. |
| Offline | Not supported | The pages need a connection to the application's server. The internet is not needed. |
| Isolated | Supported | `ISOLATED_MODE=true` stops every outbound connection. See [Isolated mode](#isolated-mode). |
| Headless | Not supported | Customers are kept up in the browser. |
| Suite-integrated | Supported | Single sign-on, figures for the dashboard and the [integrations](#integrations-with-other-jsp-it-applications) below. |

| | |
| --- | --- |
| Needs a server | Yes, one of your own. A computer in the office network is enough. |
| Internet | Not needed. Single sign-on needs its provider, which can be in your own network. |
| Local network | From the browsers to the server, and from the server to PostgreSQL if you use it |
| Sign-in | Own accounts with passwords; [single sign-on](#single-sign-on-and-business-suite) next to them or instead of them |
| Where the data is | In the database on your server |
| Data this app owns | Customers, their contacts, notes, categories and tags, the references to other systems, the audit log and its own users |
| Synchronization | None. The other apps read a customer when they need it, and their records are read when a customer's page is opened. |
| Backup and restore | See [Backup and restore](#backup-and-restore) |

### Isolated mode

`ISOLATED_MODE=true` stops every outbound connection of the application, whatever the other settings say. Single sign-on and
the suite features are off, and people sign in with passwords. The connection to the application's own database is not
affected. All files work: CSV, the export documents of other apps and the project reference file.

With Docker Compose, add the line to `.env` and run `docker compose up -d`. In an installation from a release, add it to
`.env` and run `php artisan optimize`. Then check the log:

```bash
docker compose logs app | grep -i isolated
```

- **You see that it is on**: the log names the settings that are ignored, without their values. Administrators have a
  badge in the header and the same list in **Settings**. A value that is neither `true` nor `false` stops the start.
- **Nobody has a password?** When everyone has used single sign-on, the sign-in page has a link for setting an
  administrator's password. As there is data already, it asks for a code. Opening the page writes the code to the log of
  the server: `docker compose logs app | grep code`. It works for an hour.
- **Links stay**: a customer still shows its references. Opening a link is done by your browser, not by the application.

### When something is not available

- **The application's server or database**: the pages do not work until it answers. A form that is not saved is lost if
  the page is closed.
- **The internet**: no effect, unless your single sign-on provider is there.
- **The single sign-on provider**: signing in through it is not possible. People who are signed in go on, and passwords
  work if they are on.
- **Another application**: the customer's page and the import tell which one does not answer, and show the others.

### Examples

- **A small office on its own**: `docker compose up -d` as in [Quick start](#quick-start), and the customer list from a
  spreadsheet as CSV.
- **With the other apps**: single sign-on is set up for all of them, and the customers of Quotation Calculator and Contract
  Reminder are brought here once. After that a new customer is added here.
- **In a closed network**: build the image where there is internet, carry it in as a file and start it with
  `ISOLATED_MODE=true` in `.env`.

  ```bash
  docker compose build && docker save -o customer-management.tar customer-management:local   # with internet
  docker load -i customer-management.tar && docker compose up -d --no-build                   # in the closed network
  ```

**Limitations**: no offline use, no files attached to a customer, no sending of email, and every user sees every customer. How
the modes work in the whole suite:
[operating modes](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/operating-modes.md).

## Integrations with other JSP-IT applications

Every integration is optional. Those between servers need single sign-on, and without the settings nothing is shown or asked.

| Application | Integration | Data exchanged | Requirements |
| --- | --- | --- | --- |
| Quotation Calculator, Contract Reminder | [Customers brought here](#bringing-customers-from-the-other-apps), once | Name, business ID, contact person, email, phone and address, and a link back | `SUITE_DIRECTORY_URLS`, or the app's export file |
| Timesheet | Customers brought here, once | Name and business ID | Timesheet's export file |
| Quotation Calculator, Contract Reminder, Timesheet | [Customer directory](#customers-for-the-other-apps), from this app | A customer's name, business ID, main contact, address and a link | Their `SUITE_DIRECTORY_URL` set to this app |
| Apps that have records of a customer | [Records on the customer's page](#records-of-the-other-apps), to this app, not stored | Title, status, date and a link of quotations, contracts, projects, invoices and meetings | `SUITE_CUSTOMER_RECORDS_URLS`, and a version of the app that gives them. No released app does yet. |
| Mileage Tracker and other apps without a server | [Project reference file](docs/import-and-export.md#project-reference-file), from this app | The names and ids of the customers you choose | A version of the app that reads the file. Works in every mode. |
| Business Suite | Dashboard, from this app | Figures, and customers and notes added today | This app in the suite |
| Business Suite | Bell and messages, to this app | The number of unread notifications and the administrators' messages | `SUITE_URL` |
| Business Suite | Example data, export and import, both ways | Removable example records; all data as one JSON file for moving to another server | The `admin` role |
| Excel, LibreOffice | CSV files, both ways | Customers and their main contacts | None: works in every mode |

- **Sign-in and roles**: every call has the signed-in person's own access token, so each app gives only what that person
  may see there. After a password sign-in the calls to other apps are not possible.
- **Who owns the data**: customers belong here. Quotations, contracts, projects, hours and invoices belong to their own apps.
  Another app that has copied a customer's details keeps its copy, and a document that has been sent does not change.
- **When the other app is away**: it is told by name after at most 5 seconds, and the others are shown.
- **In isolated mode** the integrations are off, and this app does not answer the other apps either. The files work.

How the apps of the suite work together:
[app connections](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/app-connections.md).

### Bringing customers from the other apps

There are two ways, and both have the same preview, choices and comparison afterwards. Nothing changes in the source.

- **From the app's export file**: an administrator downloads the app's data in Business Suite, and an editor gives the file
  on the **Import** page. Only the customers are read.
- **Directly**: with `SUITE_DIRECTORY_URLS` the **Import** page has **From the other apps directly**. It searches every app's
  customers with your own sign-in. An app gives at most 50 at a time, so use the file for a large register.

Each customer remembers where it was brought from. A second import recognizes it, so the same customer does not come twice.

### Customers for the other apps

An app whose `SUITE_DIRECTORY_URL` is this app's address can search the customers and fill in its own form.
`GET /api/suite/directory` answers, for every role: see [the endpoints](#suite-endpoints). Archived and merged customers are
not found in a search, but a link to them keeps working.

### Records of the other apps

With `SUITE_CUSTOMER_RECORDS_URLS` the customer's page has **In the other apps**. The apps are asked at the same time when the
page is open, and nothing they answer is stored. An app can know the customer by another record than the one here, so
each app is told the customer's references in other apps and the ids of the customers that were merged into it, at most the 50
newest. That is how the quotations of a customer that was imported from Quotation Calculator are found also without a business
ID. An app that does not know this parameter yet finds only its records with this customer's id or business ID.

## Configuration

All settings are environment variables (or `.env` lines):

| Variable | Default | Description |
| --- | --- | --- |
| `APP_URL` | `http://localhost:8080` | Public address, used in the links that other apps get. |
| `APP_KEY` | generated | Encryption key. In Docker it is generated once and kept in `/data/app_key`; set it yourself to manage it elsewhere. |
| `APP_LOCALE` | `fi` | Default language (`fi` or `en`) for new users, the sign-in page and the sample data. |
| `APP_TIMEZONE` | `Europe/Helsinki` | Time zone. |
| `DB_CONNECTION` | `sqlite` | `sqlite` or `pgsql` (with `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). |
| `DB_DATABASE` | `/data/database.sqlite` (Docker) | SQLite file or PostgreSQL database name. |
| `SESSION_LIFETIME` | `120` | Minutes of inactivity before signing out. |
| `SESSION_SECURE_COOKIE` | `false` | Set to `true` behind HTTPS. |
| `TRUSTED_PROXIES` | *(none)* | Reverse proxy addresses (comma-separated, or `*`). Without it everybody behind the proxy shares one address in the sign-in limits. |
| `SEED_DEMO_DATA` | `false` | Docker: add the sample data at start-up if there are no customers. |
| `RUN_MIGRATIONS` | `true` | Docker: run database migrations at start-up. |
| `HTTP_PORT` | `8080` | Compose: host port of the application. |
| `ISOLATED_MODE` | `false` | `true` stops every outbound connection, whatever the other settings say. See [Isolated mode](#isolated-mode). |
| `OIDC_ISSUER` | *(none)* | Single sign-on provider, for example `https://auth.example.com/realms/jsp-suite`. Turns single sign-on on. See [Single sign-on](#single-sign-on-and-business-suite). |
| `OIDC_CLIENT_ID` | `customer-management` | The application's client id at the provider. |
| `OIDC_CLIENT_SECRET` | *(none)* | The client secret (or `OIDC_CLIENT_SECRET_FILE` with the path of a file that holds it). |
| `OIDC_PROVIDER_NAME` | *(none)* | Name on the sign-in button, for example `Business Suite`. |
| `AUTH_LOCAL_LOGIN` | `true` | `false` turns off password sign-in, first-run setup and user and password management when single sign-on is on. |
| `SUITE_URL` | *(none)* | Address of the Business Suite dashboard, linked from the header. With single sign-on the header also gets the suite's bell and messages. |
| `SUITE_INTERNAL_URL` | *(none)* | Address of the suite dashboard for calls from this server, for example `http://portal:8080`. Empty uses `SUITE_URL`. |
| `SUITE_DIRECTORY_URLS` | *(none)* | Internal addresses of the apps whose customers can be searched and brought here, separated by commas, for example `http://quotation-calculator:8080,http://contracts:8080`. Needs single sign-on. |
| `SUITE_CUSTOMER_RECORDS_URLS` | *(none)* | Internal addresses of the apps whose records are shown on a customer's page, separated by commas. Needs single sign-on. |

The container listens on port 8080, keeps its data in `/data` and tells its health at `/up`. An address that cannot work stops
the start with a message that names the setting.

## Roles and permissions

| | Viewer | Editor | Administrator |
| --- | :---: | :---: | :---: |
| See customers, contacts, notes and history | ✓ | ✓ | ✓ |
| Save a project reference file | ✓ | ✓ | ✓ |
| Add, edit, archive and merge customers; write notes | | ✓ | ✓ |
| Import customers and export them as CSV | | ✓ | ✓ |
| Change other people's notes; see other people's imports | | | ✓ |
| Delete customers permanently; see the audit log | | | ✓ |
| Manage categories, users and settings | | | ✓ |

The last active administrator cannot be demoted or deactivated in the user administration (roles that come from single
sign-on are applied as they are).

## Personal data

A customer register holds people's details. [Personal data](docs/personal-data.md) tells what is held, who sees it, how long it
stays, what a permanent deletion removes and what it cannot, and how to answer a person who asks for their own details. In short:

- Nothing is deleted by itself, except the copies of details in imports, after 30 days.
- An administrator deletes a customer permanently by typing its name. The audit log keeps only that customer number *n* was
  deleted, when and by whom.
- The audit log never has the customers' details. Notes are not given to other apps.

## Single sign-on and Business Suite

Customer Management can sign people in through an OpenID Connect provider such as Keycloak, Microsoft Entra ID or any
other standard provider. Register it at the provider as a confidential client with:

- redirect URI `APP_URL/auth/oidc/callback`, post-logout redirect URI `APP_URL/`;
- back-channel logout URL `/auth/oidc/backchannel-logout` at an address of the app that the provider's server reaches, with
  the session's id (`sid`) in the notice, if signing out elsewhere should end the sessions here (optional);
- PKCE (`S256`) and the scopes `openid profile email`;
- the person's roles for the client in the claim `resource_access.<client id>.roles` (Keycloak's client roles):
  `viewer`, `editor` or `admin`. With several roles the most privileged one counts.

Then set `OIDC_ISSUER`, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET` and `APP_URL`. Behind the suite's reverse proxy, set
`TRUSTED_PROXIES=*` and `SESSION_SECURE_COOKIE=true`. For calls between the apps each app's client must be in the audience of
the person's access token.

- **People and roles.** At each sign-in the application finds the person's user by the provider's subject, or links an
  existing user with the same email address if the provider has verified it, or creates a new user without a password. The name,
  email address and role come from the provider. A person without any of the three roles gets no access, and a user
  deactivated here stays out.
- **Single sign-on only.** With `AUTH_LOCAL_LOGIN=false` there is no password sign-in and no first-run setup, and the sign-in
  page goes straight to single sign-on.
- **Signing out** also ends the session at the provider. When the person signs out of the suite or another of its apps, a
  provider that has the back-channel logout URL tells it to this app, and the session here ends too.
- **Language.** The app is in the language the person has chosen in Business Suite, and changing it here tells it to the
  dashboard.
- **Bell and messages.** With `SUITE_URL` the header has the suite's bell and the administrators' messages. When the dashboard
  does not answer, only they are missing.

### Suite endpoints

All of them take an access token of the provider whose audience includes this app's client, answer JSON with
`Cache-Control: no-store`, and are not there (404) without single sign-on or in isolated mode. An error is
`{"error": …, "message": …}` with the message in the language of `Accept-Language`. They follow the suite's
[integration contract](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/integration.md), version 1.

| Endpoint | Role | What it gives |
| --- | --- | --- |
| `GET /api/suite/summary` | any | Customers in use, customers added in the last 30 days and, for editors and administrators, possible duplicates |
| `GET /api/suite/feed?date=&tz=` | any | The customers and notes added during the day. The text of a note is not given. |
| `GET /api/suite/directory?q=&limit=` | any | Customers in use by name, business ID, email or main contact. `q` at most 100 characters, `limit` 1–50 (20) |
| `GET /api/suite/directory?ids=` | any | The current details of at most 50 customers |
| `GET`, `POST`, `DELETE /api/suite/demo`, `PUT …/demo/links` | any to read, `admin` to change | Example data, marked in the database and removed by that mark only |
| `GET /api/suite/export`, `GET` and `POST /api/suite/import` | `admin` | [All data](docs/import-and-export.md#all-data) as one document |

An item of the directory:

```json
{
  "id": "customer:12", "name": "Asunto Oy Koivurinne", "kind": "organization", "customerNumber": "1001",
  "businessId": "0000001-9", "contactPerson": "Anna Laine", "email": "koivurinne@example.com", "phone": "040 000 0101",
  "address": "Koivurinteentie 4\n02100 Espoo", "billingAddress": "", "billingEmail": "invoices@example.net",
  "paymentTermDays": 14, "url": "https://customers.example.com/customers/12"
}
```

Missing details are empty strings, and a missing payment term is `null`. The email address and phone number are the main
contact's when the customer has none of its own. With `ids`, an archived customer has `"archived": true`, and the id of a merged
customer gives the remaining one with `"mergedFrom": ["customer:9"]`. The app has no agenda or notifications: it has nothing with a
date to come.

## Architecture

- **Laravel 13** (PHP 8.4+) with **Blade** templates and **Tailwind CSS 4** built by Vite. A few lines of plain
  JavaScript for confirmations, choosing all rows, the records of the other apps and the suite bar; every page works without it.
- **SQLite** by default; **PostgreSQL** supported and tested in CI.
- A merged customer stays in the database and leads to the remaining one, so that its id works for good. Ids are never used again.
- For finding duplicates each customer has its name, business ID, number and email address in a form that can be compared,
  calculated on every save.
- `app/Providers/IsolatedModeServiceProvider`: the gate for outbound connections. Everything that connects out uses
  Laravel's HTTP client, and a test refuses other ways.
- Docker: one image (Apache and PHP 8.5, non-root, port 8080).

```text
app/
  Customers/        saving, filters, duplicates, merging and permanent deletion
  Import/           CSV files, export documents of other apps, preview and comparison
  Directory/        search in other suite apps' directories for the import
  Records/          the other apps' records of a customer
  Http/Controllers/ pages and actions, Api/ the suite endpoints
  Oidc/ Suite/      single sign-on, calls to the other apps and the suite bar
  Demo/ Transfer/   example data, and moving everything to another installation
  Models/ Enums/ Support/
lang/fi, lang/en    translations             resources/views  Blade templates
tests/Unit          rules                    tests/Feature    pages, permissions, imports, endpoints
```

## Security

- Permissions are checked on the server for every request, forms carry CSRF tokens, and all input is validated.
- Imported files have limits for the size, rows, columns and the length of texts. CSV cells that start like formulas are
  neutralised in the export.
- Sign-in with email and password (bcrypt, at least 10 characters), a lock after five failed attempts and rate limits.
  Encrypted, `HttpOnly`, `SameSite=Strict` session cookies.
- Single sign-on with PKCE, `state` and `nonce`; tokens are checked for their signature, issuer, audience and expiry. Calls to
  other apps use the person's own token, which never goes to the browser.
- A strict Content Security Policy without inline scripts or styles. Pages with customers' details are not cached.
- No external services, CDNs, fonts or telemetry.

See [SECURITY.md](SECURITY.md) for the details and for reporting vulnerabilities.

## Backup and restore

All data is in the database: the SQLite file (`/data/database.sqlite` in Docker, `database/database.sqlite` otherwise) or your
PostgreSQL database. Back up the application key too (`/data/app_key` or `APP_KEY`): without it people must sign in again, but
no customer data is encrypted with it.

```bash
# Docker: a consistent copy of the SQLite database while the application runs
docker compose exec app rm -f /data/backup.sqlite
docker compose exec app php -r '$db = new PDO("sqlite:/data/database.sqlite"); $db->exec("VACUUM INTO \"/data/backup.sqlite\"");'
docker compose cp app:/data/backup.sqlite ./customer-management-backup.sqlite
docker compose cp app:/data/app_key ./customer-management-app_key
```

To restore, stop the application, copy the backup over `/data/database.sqlite` (for example with
`docker compose cp`), and start it again. For PostgreSQL use `pg_dump` and `pg_restore`.

A backup has the customers that were deleted after it was made: see [Personal data](docs/personal-data.md).

**Updating**: back up first, then `git pull && docker compose up -d --build`, or the new image. The database is updated at the
start.

## Development

```bash
composer install && npm ci
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
npm run dev                                  # Vite with hot reload, next to "php artisan serve"

vendor/bin/phpunit                           # tests
vendor/bin/pint                              # code style
vendor/bin/phpstan analyse                   # static analysis (Larastan, level 6)
composer audit && npm audit                  # known vulnerabilities
php scripts/check-licenses.php               # dependency licences
```

See [CONTRIBUTING.md](CONTRIBUTING.md). The screenshots are made with `scripts/screenshots.mjs` from two instances with sample
data, one in English and one in Finnish.

## License

[MIT](LICENSE) © 2026 JSP-IT. The licences of the dependencies are listed in
[docs/dependency-licenses.md](docs/dependency-licenses.md).
