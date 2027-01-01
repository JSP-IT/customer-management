# Security policy

## Reporting a vulnerability

Please **do not open a public issue** for security problems. Report them privately through GitHub's
[private vulnerability reporting](https://github.com/JSP-IT/customer-management/security/advisories/new) for this
repository. Include the affected version, a description and, if possible, steps to reproduce.

We aim to acknowledge reports within 5 business days and will agree on a fix and disclosure timeline with you.

## Supported versions

| Version | Supported |
| --- | --- |
| 0.1.x | Yes |

## Scope

Of particular interest: authentication or authorization bypass (including role escalation), session fixation or theft,
cross-site request forgery, cross-site scripting (including through the details of a customer, an imported file or another
app's answer), CSV formula injection, SQL injection, disclosure of customers' details (for example in error messages, logs
or the audit log), details that stay after a permanent deletion, and denial of service through a single request or file.

## How the application protects customers' details

- **Authentication:** every page except sign-in, first-run setup, the health check and static assets requires a
  signed-in user. Passwords are hashed with bcrypt and must be at least 10 characters. After five failed sign-ins
  the account is locked for 15 minutes; sign-in is limited to 5 attempts per minute per account and IP address and
  20 per IP address, and first-run setup to 5 per minute. Single sign-on is limited to 300 requests per minute per IP
  address, two for each sign-in. The response does not reveal whether an account exists.
  First-run setup is available only while there are no users.
- **Single sign-on (optional):** the authorization code flow with PKCE (`S256`), `state` and `nonce`, with the
  pending sign-in in a short-lived, encrypted, `HttpOnly`, `SameSite=Lax` cookie; each state works once. ID tokens
  are checked for their signature (keys from the provider's `jwks_uri`), issuer, audience, expiry and nonce. People
  are linked to users by the provider's subject, or by an email address only when the provider has verified it.
  Users created by single sign-on have no password.
- **Suite endpoints:** `/api/suite/*` accepts only signed access tokens of the provider whose audience includes the
  application's client. Every role may read the directory, the summary and the feed, as every role sees every customer in
  the application; notes are never given. Only the `admin` role adds or removes example data, and exports or imports all
  data. The endpoints answer 404 without single sign-on and in isolated mode.
- **Calls to other apps (optional):** the server asks the suite apps you configure with the person's own access token,
  which stays in the encrypted server-side session and never goes to the browser. Calls time out after 5 seconds, do not
  follow redirects, and the answers are checked (types, lengths, `http` and `https` links only) before anything is shown.
  The records of other apps are never stored.
- **Example data** is marked in the database and removed by that mark only. The example users have `.invalid` email
  addresses and no password, and are never signed in or linked by single sign-on.
- **Moving to another suite installation:** the export contains no passwords, sessions, single sign-on subjects or example
  data. The import works only while the application has no data of its own, checks the whole document before writing
  anything, writes everything in one transaction, and creates the people who are not there yet without a password and with
  the `viewer` role.
- **Sessions:** stored in the database, encrypted, `HttpOnly`, `SameSite=Strict` cookies (`Secure` with
  `SESSION_SECURE_COOKIE=true`), expiring after `SESSION_LIFETIME` minutes of inactivity. The session is
  regenerated at sign-in. Deactivating a user ends their sessions at their next request; changing a password
  signs the user out on their other devices.
- **Sign-out at the provider:** `POST /auth/oidc/backchannel-logout` ends sessions that came from single sign-on. Only
  the provider's signed logout token for the application's client is accepted, never an ID token or an access token. It
  can end sessions but not read or start any, and password sessions are never touched.
- **Authorization:** roles (viewer, editor, administrator) are checked on the server for every request. A viewer cannot
  change, export or import customers. Only an administrator deletes a customer permanently, on a page of its own where the
  customer's name is typed. There is always at least one active administrator.
- **CSRF:** every form carries a CSRF token, and cookies are `SameSite=Strict`.
- **Input validation:** every field is validated on the server. Imported files have a greatest size, number of rows and
  columns and length of texts, and are checked again when the import is done. An uploaded CSV file is kept only until its
  columns have been chosen.
- **Output:** pages escape all text. CSV cells starting with `=`, `+`, `-`, `@`, tab or carriage return are prefixed with
  `'` so that spreadsheet programs do not run them as formulas. Links are shown only for `http` and `https` addresses.
- **Audit log:** who did what, when and to which customer (its id), with the names of the changed fields but not what they
  contained. The application has no way to change or remove its rows.
- **Headers:** a strict Content Security Policy (`default-src 'self'`, no inline scripts or styles, no third-party
  sources, `frame-ancestors 'none'`), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`,
  `Referrer-Policy: same-origin`, a restrictive `Permissions-Policy`, `Strict-Transport-Security` over HTTPS, and
  `Cache-Control: no-store` for signed-in pages.
- **Secrets:** the application key is an environment variable (in Docker, the generated key is kept in `/data/app_key`
  with mode 600).
- **Logs:** the application does not log customers' details. Production runs with `APP_DEBUG=false`, so errors show a
  generic page. The web server's access log has the addresses of pages, also what was searched for.
- **Container:** the image runs as the unprivileged `www-data` user, the application code is read-only for it, and
  only `/data`, `storage` and `bootstrap/cache` are writable.
- **No external services:** no CDNs, web fonts, analytics or telemetry. The only outgoing connections are to the single
  sign-on provider and the suite apps you configure.

## Running it safely

- Serve the application over HTTPS (for example behind a reverse proxy), set `SESSION_SECURE_COOKIE=true` and
  `TRUSTED_PROXIES` to the proxy's address, and keep `APP_DEBUG=false`.
- Keep the application key and the database backups private: a backup has every customer's details, also of those who have
  been deleted since.
- Update to new releases; Dependabot keeps the dependencies current.
