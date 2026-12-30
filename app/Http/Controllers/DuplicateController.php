<?php

namespace App\Http\Controllers;

use App\Customers\Duplicates;
use App\Customers\Merge;
use App\Enums\AuditAction;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\CustomerDistinction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DuplicateController extends Controller
{
    public function index(Duplicates $duplicates): View
    {
        return view('duplicates.index', ['groups' => $duplicates->groups()]);
    }

    /** The two customers side by side. Nothing changes before the form is confirmed. */
    public function compare(Customer $customer, Customer $other): View
    {
        abort_unless(Merge::allowed($customer, $other), 404);
        $customer->load(['category', 'tags', 'contacts'])->loadCount(['activities', 'references']);
        $other->load(['category', 'tags', 'contacts'])->loadCount(['activities', 'references']);

        return view('duplicates.merge', ['customer' => $customer, 'other' => $other, 'differences' => Merge::differences($customer, $other)]);
    }

    public function merge(Request $request, Customer $customer, Customer $other, Merge $merge): RedirectResponse
    {
        abort_unless(Merge::allowed($customer, $other), 404);
        $request->validate(['confirmed' => ['accepted'], 'take' => ['array'], 'take.*' => ['in:own,other']], ['confirmed.accepted' => __('duplicates.merge.confirm_required')]);
        $take = array_keys(array_filter((array) $request->input('take', []), fn (mixed $choice) => $choice === 'other'));
        $merge->run($customer, $other, array_values(array_intersect(array_keys(Merge::differences($customer, $other)), $take)), $request->user());

        return redirect()->route('customers.show', $customer)->with('status', __('duplicates.merge.done', ['name' => $other->name]));
    }

    /** The two are different customers: the pair is not shown as duplicates again. */
    public function different(Request $request, Customer $customer, Customer $other): RedirectResponse
    {
        abort_unless(Merge::allowed($customer, $other), 404);
        $pair = [min($customer->id, $other->id), max($customer->id, $other->id)];
        $distinction = CustomerDistinction::query()->firstOrNew(['customer_id' => $pair[0], 'other_id' => $pair[1]]);
        if (! $distinction->exists) {
            $distinction->forceFill(['demo' => $customer->demo])->save();
            AuditEvent::record(AuditAction::MarkedDifferent, $request->user(), $customer, other: $other->id);
        }

        return redirect()->route('duplicates')->with('status', __('duplicates.marked_different'));
    }
}
