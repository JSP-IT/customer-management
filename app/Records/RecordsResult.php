<?php

namespace App\Records;

use App\Suite\CallState;

/** One app's records of a customer, or why there are none. */
final readonly class RecordsResult
{
    /**
     * @param  list<array{id: string, kind: string, title: string, statusText: string, date: string, url: string}>  $items  The newest first.
     * @param  bool  $more  The app has more records than these.
     */
    public function __construct(public CallState $state, public string $app, public string $appName, public array $items = [], public bool $more = false) {}
}
