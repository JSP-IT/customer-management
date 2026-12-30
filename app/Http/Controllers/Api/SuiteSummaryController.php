<?php

namespace App\Http\Controllers\Api;

use App\Customers\Duplicates;
use App\Http\Controllers\DashboardController;
use App\Models\Customer;
use App\Oidc\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/summary: the numbers that the Business Suite dashboard shows for this application (integration
 * contract 1), counted exactly as on the application's own dashboard. Possible duplicates are only for those who can
 * merge them.
 */
class SuiteSummaryController extends SuiteController
{
    public function __invoke(Request $request, Duplicates $duplicates): JsonResponse
    {
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $locale = $this->locale($request);
        $item = fn (string $id, int $value, string $tone, string $path) => [
            'id' => $id,
            'label' => __('sso.summary.'.$id, ['days' => DashboardController::NEW_DAYS], $locale),
            'value' => $value,
            'tone' => $value === 0 ? 'neutral' : $tone,
            'url' => Settings::baseUrl().$path,
        ];
        $items = [
            $item('customers', Customer::query()->active()->count(), 'neutral', route('customers.index', [], false)),
            $item('new_customers', DashboardController::added()->count(), 'neutral', route('dashboard', [], false)),
        ];
        if ($user->canEdit()) {
            $items[] = $item('duplicates', $duplicates->count(), 'warning', route('duplicates', [], false));
        }

        return $this->answer(['items' => $items]);
    }
}
