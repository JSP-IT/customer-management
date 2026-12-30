<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The audit log, the newest first. Only for reading: the application has no way to change or remove its rows. */
class AuditController extends Controller
{
    public function __invoke(Request $request): View
    {
        $customer = $request->query('customer');
        $customer = is_string($customer) && ctype_digit($customer) && strlen($customer) < 18 ? (int) $customer : null;

        return view('admin.audit', [
            'customerId' => $customer,
            'events' => AuditEvent::query()->with(['user', 'customer'])
                ->when($customer !== null, fn ($q) => $q->where(fn ($w) => $w->where('customer_id', $customer)->orWhere('other_id', $customer)))
                ->orderByDesc('happened_at')->orderByDesc('id')->paginate(50)->withQueryString(),
        ]);
    }
}
