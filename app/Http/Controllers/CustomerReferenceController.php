<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\CustomerReference;
use App\Support\Text;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The customer's records in other systems. Imports add them; here a person can name one, or remove one. */
class CustomerReferenceController extends Controller
{
    public function store(Request $request, Customer $customer): RedirectResponse
    {
        self::notMerged($customer);
        $request->merge(['app' => Str::slug((string) $request->string('app'))]);
        $data = $request->validate([
            'app' => ['required', 'string', 'regex:'.CustomerReference::APP],
            'record_id' => ['required', 'string', 'regex:'.CustomerReference::RECORD_ID, Rule::unique('customer_references', 'record_id')->where('app', $request->input('app'))],
            'url' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (Text::webAddress($value) === null) {
                    $fail(__('validation.custom.web_address'));
                }
            }],
        ], ['record_id.unique' => __('validation.custom.reference_taken'), 'record_id.regex' => __('validation.custom.record_id')]);
        DB::transaction(function () use ($request, $customer, $data) {
            $reference = new CustomerReference([...$data, 'title' => $customer->name]);
            $reference->forceFill(['customer_id' => $customer->id, 'demo' => $customer->demo])->save();
            AuditEvent::record(AuditAction::ReferenceAdded, $request->user(), $customer);
        });

        return $this->back($customer, __('customers.references.added'));
    }

    public function destroy(Request $request, Customer $customer, CustomerReference $reference): RedirectResponse
    {
        self::notMerged($customer);
        DB::transaction(function () use ($request, $customer, $reference) {
            $reference->delete();
            AuditEvent::record(AuditAction::ReferenceRemoved, $request->user(), $customer);
        });

        return $this->back($customer, __('customers.references.removed'));
    }

    private function back(Customer $customer, string $message): RedirectResponse
    {
        return redirect()->to(route('customers.show', $customer).'#references')->with('status', $message);
    }
}
