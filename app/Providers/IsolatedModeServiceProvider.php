<?php

namespace App\Providers;

use App\Support\IsolatedMode;
use App\Support\OutboundRefused;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Message\RequestInterface;

/**
 * The one gate for outbound connections. In isolated mode every request of the Http client refuses before it opens a
 * connection, and the log stays on this computer. So everything that connects out has to use the Http client: a test
 * refuses other ways out. The application sends no email.
 */
class IsolatedModeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (! IsolatedMode::on()) {
            return;
        }
        // Found once, before the log channels change: a cached configuration already has the names.
        if (! is_array(config('isolated.ignored'))) {
            config(['isolated.ignored' => IsolatedMode::findIgnored()]);
        }
        config(['logging.channels' => IsolatedMode::localLogChannels((array) config('logging.channels'))]);

        $this->callAfterResolving(Factory::class, function (Factory $http): void {
            $http->globalRequestMiddleware(fn (RequestInterface $request): RequestInterface => throw new OutboundRefused);
        });
    }

    public function boot(): void
    {
        // "php artisan optimize" is part of the start: the Docker image runs it every time, and so does an installation.
        $this->optimizes(optimize: 'isolated:report', key: 'isolated mode');
    }
}
