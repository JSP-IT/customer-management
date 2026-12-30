<?php

namespace App\Http\Controllers;

use App\Customers\Duplicates;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\CustomerImport;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Days that "added lately" covers. */
    public const NEW_DAYS = 30;

    public function __invoke(Request $request, Duplicates $duplicates): View
    {
        $user = $request->user();
        CustomerImport::removeOld();

        return view('dashboard', [
            'organization' => Setting::current()->organization_name,
            'counts' => [
                'active' => Customer::query()->active()->count(),
                'new' => self::added()->count(),
                'duplicates' => $duplicates->count(),
                'archived' => Customer::query()->current()->whereNotNull('archived_at')->count(),
            ],
            'activities' => Activity::query()->with(['customer', 'creator'])->orderByDesc('happened_on')->orderByDesc('id')->limit(8)->get(),
            'recent' => Customer::query()->active()->with(['category', 'mainContact'])->orderByDesc('created_at')->orderByDesc('id')->limit(6)->get(),
            'unfinished' => $user->canEdit() ? CustomerImport::query()->visibleTo($user)->where('status', '<>', CustomerImport::DONE)->count() : 0,
        ]);
    }

    /** @return Builder<Customer> The customers in use that were added lately. */
    public static function added(): Builder
    {
        return Customer::query()->active()->where('created_at', '>=', today()->subDays(self::NEW_DAYS)->toDateTimeString());
    }
}
