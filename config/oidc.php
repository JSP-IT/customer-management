<?php

/*
| Single sign-on through an OpenID Connect provider, such as the Keycloak of Business Suite (integration
| contract 1). Single sign-on is on when OIDC_ISSUER is set. The redirect URIs are built from APP_URL:
| APP_URL/auth/oidc/callback after sign-in and APP_URL/ after sign-out.
*/

$secret = (string) env('OIDC_CLIENT_SECRET', '');
$secretFile = (string) env('OIDC_CLIENT_SECRET_FILE', '');
if ($secret === '' && $secretFile !== '' && is_readable($secretFile)) {
    $secret = trim((string) file_get_contents($secretFile));
}

return [
    // Issuer URL, e.g. https://auth.example.com/realms/jsp-suite. Empty turns single sign-on off.
    'issuer' => rtrim(trim((string) env('OIDC_ISSUER', '')), '/'),

    // The application's client id at the provider.
    'client_id' => (string) env('OIDC_CLIENT_ID', 'customer-management'),

    // Client secret (confidential client), from OIDC_CLIENT_SECRET or the file named by OIDC_CLIENT_SECRET_FILE.
    'client_secret' => $secret,

    // Set when OIDC_CLIENT_SECRET_FILE names a file that cannot be read, so that the start-up check can say so.
    'client_secret_file_missing' => $secret === '' && $secretFile !== '' && ! is_readable($secretFile) ? $secretFile : null,

    // Name on the sign-in button, e.g. "Business Suite". Empty shows a translated "single sign-on".
    'provider_name' => trim((string) env('OIDC_PROVIDER_NAME', '')),

    // false: no password sign-in, first-run setup or password management; people are managed at the provider.
    // Needs OIDC_ISSUER.
    'local_login' => (bool) env('AUTH_LOCAL_LOGIN', true),

    // Address of the Business Suite dashboard, linked from the header. Empty hides the link.
    'suite_url' => rtrim(trim((string) env('SUITE_URL', '')), '/'),

    // Address of the suite dashboard for calls from this server, e.g. http://portal:8080 inside the suite's Compose
    // network: the suite bar asks it for the person's unread notifications and the administrators' messages. Empty uses
    // SUITE_URL.
    'suite_internal_url' => rtrim(trim((string) env('SUITE_INTERNAL_URL', '')), '/'),

    // Internal addresses of the suite apps whose customers can be searched and brought here (GET /api/suite/directory),
    // such as Quotation Calculator and Contract Reminder, separated by commas, e.g. http://quotes:8080,http://contracts:8080.
    // Works with single sign-on only; empty hides the search.
    'directory_urls' => trim((string) env('SUITE_DIRECTORY_URLS', '')),

    // Internal addresses of the suite apps whose records of a customer are shown on the customer's page
    // (GET /api/suite/customer-records), separated by commas. Works with single sign-on only; empty hides them.
    'customer_records_urls' => trim((string) env('SUITE_CUSTOMER_RECORDS_URLS', '')),

    // Seconds that the provider's discovery document and signing keys are cached.
    'cache_seconds' => 300,
];
