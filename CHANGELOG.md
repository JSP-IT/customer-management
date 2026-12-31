# Changelog

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- The answers of the other apps are told apart also when they come in another order than the apps are in the setting. The records of one
  app could be under the name of another.
- An app of Business Suite that has not answered yet, for example because the person has no access to it, is called by its name
  and not *Another app*. The name comes from the host name of its address.

### Changed

- The records of the other apps on a customer's page are found also by the customer's references in other apps, and by the ids of
  all the customers that were merged into it (at most the 50 newest) instead of four. The old quotations of a customer that was
  imported from Quotation Calculator are now shown also without a business ID. The other apps need a version that takes `refs`.
- The example data fits with that of the other apps in Business Suite: the days of the club room renovation are those of its
  quotation, and the gym has the same name, contact and address everywhere.

## [0.1.0] - 2026-12-30

### Added

- Customers: organisations and private people with a business ID, customer number, contact details, billing address and
  email, payment term, category, tags and notes. Several contacts for each. A wrong check digit in a Finnish business ID is a
  warning.
- What has happened with a customer: notes, calls, emails, meetings and visits.
- Search, filters and pages for the list; archiving and taking back into use.
- Import from any CSV file with a choice of what each column is, and from the export documents of Quotation Calculator,
  Contract Reminder and Timesheet, with a preview, marked duplicates, a choice for each customer and a comparison afterwards.
- Possible duplicates, and merging two customers with a confirmation. The merged customer's id leads to the remaining one.
- CSV export, and a project reference file with the names and ids of chosen customers.
- References to the same customer in other systems.
- Viewer, editor and administrator roles, an audit log without the customers' details, and permanent deletion of a customer by an
  administrator.
- Single sign-on with OpenID Connect, and for Business Suite: figures, today's changes, the customer directory with the current
  details of customers by their ids, example data, and export and import of all data. The customers of other apps can be brought
  directly from their directories, and their records of a customer are shown on the customer's page.
- Isolated mode without any outbound connections.
- Finnish and English, a dark theme, a Docker image, SQLite and PostgreSQL.

[Unreleased]: https://github.com/JSP-IT/customer-management/commits/main
[0.1.0]: https://github.com/JSP-IT/customer-management/releases/tag/v0.1.0
