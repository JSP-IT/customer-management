<?php

namespace App\Oidc;

use App\Support\IsolatedMode;

/**
 * The single sign-on and suite settings (config/oidc.php) and the addresses built from APP_URL. In isolated mode every
 * setting that would connect out reads as empty, so all that depends on them is off.
 */
final class Settings
{
    /** Single sign-on is on when an issuer is configured. */
    public static function enabled(): bool
    {
        return self::issuer() !== '';
    }

    public static function issuer(): string
    {
        return self::outbound('oidc.issuer');
    }

    public static function clientId(): string
    {
        return (string) config('oidc.client_id');
    }

    public static function clientSecret(): string
    {
        return (string) config('oidc.client_secret');
    }

    /** Name on the sign-in button, or null for the generic text. */
    public static function providerName(): ?string
    {
        $name = (string) config('oidc.provider_name');

        // The suite's own settings have had the product's name, but the suite is called Business Suite in the texts.
        return $name === '' ? null : ($name === 'JSP-IT Business Suite' ? 'Business Suite' : $name);
    }

    /** Password sign-in is available. It is always available without single sign-on. */
    public static function localLogin(): bool
    {
        return ! self::enabled() || (bool) config('oidc.local_login');
    }

    /** Address of the Business Suite dashboard, or an empty string. */
    public static function suiteUrl(): string
    {
        return self::outbound('oidc.suite_url');
    }

    /** Address of the suite dashboard for calls from this server: SUITE_INTERNAL_URL, or SUITE_URL. */
    public static function suiteInternalUrl(): string
    {
        $internal = self::outbound('oidc.suite_internal_url');

        return $internal !== '' ? $internal : self::suiteUrl();
    }

    /** The suite bar (the bell and the administrators' messages) is there: SUITE_URL is set and single sign-on is on. */
    public static function suiteBarEnabled(): bool
    {
        return self::enabled() && self::suiteUrl() !== '';
    }

    /**
     * Internal base URLs of the suite apps whose customers can be brought here (SUITE_DIRECTORY_URLS, such as Quotation
     * Calculator and Contract Reminder), without trailing slashes, each once, in the order given.
     *
     * @return list<string>
     */
    public static function directoryUrls(): array
    {
        return self::urls('oidc.directory_urls');
    }

    /** Customers can be searched in other apps: SUITE_DIRECTORY_URLS is set and single sign-on is on. */
    public static function directoryEnabled(): bool
    {
        return self::enabled() && self::directoryUrls() !== [];
    }

    /**
     * Internal base URLs of the suite apps whose records of a customer are shown on the customer's page
     * (SUITE_CUSTOMER_RECORDS_URLS), without trailing slashes, each once, in the order given.
     *
     * @return list<string>
     */
    public static function customerRecordsUrls(): array
    {
        return self::urls('oidc.customer_records_urls');
    }

    /** The records of other apps are shown: SUITE_CUSTOMER_RECORDS_URLS is set and single sign-on is on. */
    public static function customerRecordsEnabled(): bool
    {
        return self::enabled() && self::customerRecordsUrls() !== [];
    }

    /** @return list<string> */
    private static function urls(string $key): array
    {
        $urls = array_map(fn (string $url) => rtrim(trim($url), '/'), explode(',', self::outbound($key)));

        return array_values(array_unique(array_filter($urls, fn (string $url) => $url !== '')));
    }

    /** The application's public base URL (APP_URL) without a trailing slash. */
    public static function baseUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public static function redirectUri(): string
    {
        return self::baseUrl().'/auth/oidc/callback';
    }

    public static function postLogoutRedirectUri(): string
    {
        return self::baseUrl().'/';
    }

    /** Scheme and host of the issuer, for the Content Security Policy. */
    public static function issuerOrigin(): string
    {
        $parts = parse_url(self::issuer());
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * Configuration errors that keep the application from starting.
     *
     * @return list<string>
     */
    public static function problems(): array
    {
        if (IsolatedMode::parse(config('isolated.mode')) === null) {
            return ['ISOLATED_MODE must be true or false.'];
        }
        $problems = [];
        $issuer = self::issuer();
        if ($issuer === '') {
            if (! IsolatedMode::on() && ! (bool) config('oidc.local_login')) {
                $problems[] = 'AUTH_LOCAL_LOGIN=false needs single sign-on: set OIDC_ISSUER.';
            }
        } else {
            if (! self::isHttpUrl($issuer)) {
                $problems[] = 'OIDC_ISSUER must start with https:// or http://.';
            }
            if (self::clientId() === '') {
                $problems[] = 'OIDC_CLIENT_ID must not be empty.';
            }
            if (is_string(config('oidc.client_secret_file_missing'))) {
                $problems[] = 'OIDC_CLIENT_SECRET_FILE cannot be read: '.config('oidc.client_secret_file_missing').'.';
            } elseif (self::clientSecret() === '') {
                $problems[] = 'OIDC_CLIENT_SECRET (or OIDC_CLIENT_SECRET_FILE) is required with OIDC_ISSUER.';
            }
            if (! self::isHttpUrl(self::baseUrl())) {
                $problems[] = 'APP_URL must be the public https:// or http:// address: the sign-in redirect address is built from it.';
            }
        }
        if (self::suiteUrl() !== '' && ! self::isHttpUrl(self::suiteUrl())) {
            $problems[] = 'SUITE_URL must start with https:// or http://.';
        }
        $internal = self::outbound('oidc.suite_internal_url');
        if ($internal !== '' && ! self::isHttpUrl($internal)) {
            $problems[] = 'SUITE_INTERNAL_URL must start with https:// or http://.';
        }
        foreach (['SUITE_DIRECTORY_URLS' => self::directoryUrls(), 'SUITE_CUSTOMER_RECORDS_URLS' => self::customerRecordsUrls()] as $name => $urls) {
            if (array_filter($urls, fn (string $url) => ! self::isHttpUrl($url)) !== []) {
                $problems[] = $name.' must be addresses that start with https:// or http://, separated by commas.';
            }
        }

        return $problems;
    }

    /** A setting that leads to an outbound connection: empty in isolated mode. */
    private static function outbound(string $key): string
    {
        return IsolatedMode::on() ? '' : (string) config($key);
    }

    private static function isHttpUrl(string $url): bool
    {
        return (str_starts_with($url, 'https://') || str_starts_with($url, 'http://')) && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}
