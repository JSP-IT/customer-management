Customer Management 0.1.1 fixes the single sign-on of a large office and a message in Finnish.

## Fixed

- Single sign-on lets a large office in: 300 requests a minute from one network address instead of 30, which was full after 15 people had signed in from behind the same address.
- A note of a day to come is refused with the date in the form of the person's language (10.3.2026, or 10 Mar 2026). The Finnish message had the English word "today" in it.

## Upgrading

Take a backup first, as before every update. Then pull the new image and restart the container, or replace the application. No database changes and no new settings.

Business Suite 0.21.0 uses this version, and so does 0.20.0 after `docker compose pull && docker compose up -d`.

## Downloads

The container image is `ghcr.io/jsp-it/customer-management:0.1.1` (or `:0.1`), for `linux/amd64` and `linux/arm64`. `customer-management-v0.1.1.tar.gz` and `.zip` have the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/customer-management/blob/main/CHANGELOG.md) for details.
