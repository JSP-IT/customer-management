<?php

namespace App\Http\Controllers\Api;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/feed: the person's day for the "Today" feed of the Business Suite dashboard (integration contract 1).
 * Activity only: the customers added and the notes, calls, emails, meetings and visits written down during the day. The
 * application has nothing with a date to come, so there are no agenda items. The text of a note is not given.
 */
class SuiteFeedController extends SuiteController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $day = $this->day($request);
        if ($day instanceof JsonResponse) {
            return $day;
        }
        $passed = self::passed($day);
        $locale = $this->locale($request);

        return $this->feed($day, $passed === null ? [] : [...$this->added($user, $passed, $day, $locale), ...$this->written($user, $passed, $day, $locale)]);
    }

    /**
     * @param  array{string, string}  $passed
     * @return list<array{sort: array<int, int|string>, item: array<string, mixed>}>
     */
    private function added(User $user, array $passed, CarbonImmutable $day, string $locale): array
    {
        return Customer::query()->current()->with('creator')
            ->whereBetween('created_at', $passed)
            // The person's own first, so that a large import does not hide them.
            ->orderByRaw('case when created_by = ? then 0 else 1 end', [$user->id])->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::MAX_FEED_ITEMS)
            ->get()
            ->map(fn (Customer $c) => $this->row(
                'customer:'.$c->id.':added', $c->created_at->setTimezone($day->getTimezone()),
                __('sso.feed.added', ['name' => $c->name], $locale), $c->creator, $c, $user, $locale,
            ))
            ->values()->all();
    }

    /**
     * @param  array{string, string}  $passed
     * @return list<array{sort: array<int, int|string>, item: array<string, mixed>}>
     */
    private function written(User $user, array $passed, CarbonImmutable $day, string $locale): array
    {
        return Activity::query()->with(['creator', 'customer'])
            ->whereBetween('created_at', $passed)
            ->orderByRaw('case when created_by = ? then 0 else 1 end', [$user->id])->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::MAX_FEED_ITEMS)
            ->get()
            ->map(fn (Activity $a) => $this->row(
                'activity:'.$a->id, $a->created_at->setTimezone($day->getTimezone()),
                __('sso.feed.'.$a->kind->value, ['name' => (string) $a->customer?->name], $locale), $a->creator, $a->customer, $user, $locale,
            ))
            ->values()->all();
    }

    /** @return array{sort: array<int, int|string>, item: array<string, mixed>} */
    private function row(string $id, CarbonImmutable $at, string $title, ?User $by, ?Customer $customer, User $user, string $locale): array
    {
        return [
            'sort' => [$at->getTimestamp(), 0, 0, $title],
            'item' => $this->feedItem(
                $id, 'activity', $at, false, $title,
                $by === null ? null : __('sso.feed.by', ['name' => $by->name], $locale),
                'neutral', route('customers.show', $customer, false), $by?->id === $user->id,
            ),
        ];
    }
}
