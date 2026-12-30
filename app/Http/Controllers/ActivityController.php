<?php

namespace App\Http\Controllers;

use App\Enums\ActivityKind;
use App\Enums\AuditAction;
use App\Models\Activity;
use App\Models\AuditEvent;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Notes and other things that have happened with a customer. A person changes their own, an administrator any. */
class ActivityController extends Controller
{
    public function store(Request $request, Customer $customer): RedirectResponse
    {
        self::notMerged($customer);
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $customer, $data) {
            $activity = new Activity($data);
            $activity->forceFill(['customer_id' => $customer->id, 'created_by' => $request->user()->id, 'demo' => $customer->demo])->save();
            AuditEvent::record(AuditAction::ActivityAdded, $request->user(), $customer);
        });

        return $this->back($customer, __('customers.activities.added'));
    }

    public function edit(Request $request, Customer $customer, Activity $activity): View
    {
        self::notMerged($customer);
        abort_unless($activity->changeableBy($request->user()), 403);

        return view('customers.activity', ['customer' => $customer, 'activity' => $activity]);
    }

    public function update(Request $request, Customer $customer, Activity $activity): RedirectResponse
    {
        self::notMerged($customer);
        abort_unless($activity->changeableBy($request->user()), 403);
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $customer, $activity, $data) {
            $activity->update($data);
            AuditEvent::record(AuditAction::ActivityUpdated, $request->user(), $customer);
        });

        return $this->back($customer, __('customers.activities.saved'));
    }

    public function destroy(Request $request, Customer $customer, Activity $activity): RedirectResponse
    {
        self::notMerged($customer);
        abort_unless($activity->changeableBy($request->user()), 403);
        DB::transaction(function () use ($request, $customer, $activity) {
            $activity->delete();
            AuditEvent::record(AuditAction::ActivityRemoved, $request->user(), $customer);
        });

        return $this->back($customer, __('customers.activities.removed'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'activity_kind' => ['required', Rule::enum(ActivityKind::class)],
            'happened_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1990-01-01', 'before_or_equal:today'],
            'body' => ['required', 'string', 'max:'.Activity::MAX_LENGTH],
        ]);

        return ['kind' => $data['activity_kind'], 'happened_on' => $data['happened_on'], 'body' => str_replace("\r\n", "\n", $data['body'])];
    }

    private function back(Customer $customer, string $message): RedirectResponse
    {
        return redirect()->to(route('customers.show', $customer).'#activities')->with('status', $message);
    }
}
