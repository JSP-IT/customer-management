<?php

namespace App\Suite;

use App\Oidc\SessionTokens;
use App\Support\SuiteApps;
use App\Support\Text;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reads from other apps of the suite at the same time, from the server and with the signed-in person's own access token,
 * so that each app applies the person's own role there. An app has 5 seconds, redirects are not followed, and one app
 * that fails does not hide the others.
 */
final class SuiteCalls
{
    /** Seconds to wait for the other apps. */
    public const TIMEOUT = 5;

    public function __construct(private readonly SessionTokens $tokens) {}

    /**
     * The JSON answers of GET requests in the order of $calls. An answer that is not 200 with an object of contract 1 has
     * no `json`.
     *
     * @param  list<array{url: string, query: array<string, string|int>}>  $calls  The base address of the app and the query.
     * @return list<array{state: CallState, app: string, name: string, json: array<string, mixed>}>
     */
    public function get(Request $request, string $path, array $calls, string $locale): array
    {
        if ($calls === []) {
            return [];
        }
        $token = $this->tokens->accessToken($request);
        if ($token === null) {
            return array_map(fn (array $call) => $this->failed(CallState::SignIn, $call['url']), $calls);
        }
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (array $call) => $pool->withToken($token)->acceptJson()->withHeaders(['Accept-Language' => $locale])
                ->timeout(self::TIMEOUT)->connectTimeout(self::TIMEOUT)->withoutRedirecting()
                ->get($call['url'].$path, $call['query']),
            $calls,
        ));

        // They come in the order in which the apps answered, with the number of the call as the key.
        return array_map(fn (array $call, int $i) => $this->answer($call['url'], $path, $responses[$i] ?? null), $calls, array_keys($calls));
    }

    /** @return array{state: CallState, app: string, name: string, json: array<string, mixed>} */
    private function answer(string $url, string $path, mixed $response): array
    {
        if (! $response instanceof Response) {
            Log::warning('An app of the suite is not reachable.', ['path' => $path, 'error' => is_object($response) ? $response::class : gettype($response)]);

            return $this->failed(CallState::Unreachable, $url);
        }
        $state = match (true) {
            $response->status() === 200 => CallState::Ok,
            $response->status() === 401 => CallState::SignIn,
            $response->status() === 403 => CallState::Forbidden,
            in_array($response->status(), [404, 405], true) => CallState::Unsupported,
            default => CallState::Unreachable,
        };
        if ($state !== CallState::Ok) {
            if ($state === CallState::Unreachable) {
                Log::warning('An app of the suite answered with an error.', ['path' => $path, 'status' => $response->status()]);
            }

            return $this->failed($state, $url);
        }
        $json = $response->json();
        $app = is_array($json) ? ($json['app'] ?? null) : null;
        if (! is_array($json) || ($json['contract'] ?? null) !== 1 || ! is_string($app) || preg_match('/^[a-z0-9-]{1,40}$/', $app) !== 1
            || ! is_array($json['items'] ?? null) || ! array_is_list($json['items'])) {
            Log::warning('The answer of an app of the suite does not have the expected shape.', ['path' => $path]);

            return $this->failed(CallState::Unreachable, $url);
        }
        // Remembered, so that the app can be named when it does not answer.
        Cache::put(self::key($url), $app, now()->addDays(30));

        return ['state' => CallState::Ok, 'app' => $app, 'name' => SuiteApps::name($app, Text::line($json['name'] ?? null, 100)), 'json' => $json];
    }

    /** @return array{state: CallState, app: string, name: string, json: array<string, mixed>} */
    private function failed(CallState $state, string $url): array
    {
        // The app tells its name when it answers. Until then, for example to a person who has no access to it, its address does.
        $app = Cache::get(self::key($url));
        $app = is_string($app) ? $app : SuiteApps::ofAddress($url);

        return ['state' => $state, 'app' => $app ?? '', 'name' => $app === null ? __('app.another_app') : SuiteApps::name($app), 'json' => []];
    }

    private static function key(string $url): string
    {
        return 'suite-app:'.sha1($url);
    }
}
