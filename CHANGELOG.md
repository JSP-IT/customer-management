# Changelog

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.1] - 2027-01-01

### Fixed

- Single sign-on lets a large office in: 300 requests a minute from one network address instead of 30, which was full after
  15 people had signed in from behind the same address.
- A note of a day to come is refused with the date in the form of the person's language (10.3.2026, or 10 Mar 2026). The
  Finnish message had the English word "today" in it.

## [0.1.0] - 2027-01-01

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

[Unreleased]: https://github.com/JSP-IT/customer-management/compare/v0.1.1...HEAD
[0.1.1]: https://github.com/JSP-IT/customer-management/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/JSP-IT/customer-management/releases/tag/v0.1.0
