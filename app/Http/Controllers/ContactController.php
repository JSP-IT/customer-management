<?php

namespace App\Http\Controllers;

use App\Customers\CustomerWriter;
use App\Enums\AuditAction;
use App\Models\AuditEvent;
use App\Models\Contact;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function create(Customer $customer): View
    {
        self::notMerged($customer);

        return view('customers.contact', ['customer' => $customer, 'contact' => new Contact]);
    }

    public function store(Request $request, Customer $customer): RedirectResponse
    {
        self::notMerged($customer);
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $customer, $data) {
            $contact = new Contact($data);
            $contact->forceFill(['customer_id' => $customer->id, 'is_primary' => false, 'demo' => $customer->demo])->save();
            $this->primary($request, $contact);
            AuditEvent::record(AuditAction::ContactAdded, $request->user(), $customer);
        });

        return $this->back($customer, __('customers.contacts.added'));
    }

    public function edit(Customer $customer, Contact $contact): View
    {
        self::notMerged($customer);

        return view('customers.contact', ['customer' => $customer, 'contact' => $contact]);
    }

    public function update(Request $request, Customer $customer, Contact $contact): RedirectResponse
    {
        self::notMerged($customer);
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $customer, $contact, $data) {
            $contact->update($data);
            $this->primary($request, $contact);
            AuditEvent::record(AuditAction::ContactUpdated, $request->user(), $customer);
        });

        return $this->back($customer, __('customers.contacts.saved'));
    }

    public function destroy(Request $request, Customer $customer, Contact $contact): RedirectResponse
    {
        self::notMerged($customer);
        DB::transaction(function () use ($request, $customer, $contact) {
            $contact->delete();
            CustomerWriter::ensurePrimary($customer->id);
            AuditEvent::record(AuditAction::ContactRemoved, $request->user(), $customer);
        });

        return $this->back($customer, __('customers.contacts.removed'));
    }

    /** The main contact changes only by choosing another one, so that there always is one. */
    private function primary(Request $request, Contact $contact): void
    {
        $request->boolean('is_primary') ? CustomerWriter::makePrimary($contact) : CustomerWriter::ensurePrimary($contact->customer_id);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'title' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'max:255', 'email'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);
    }

    private function back(Customer $customer, string $message): RedirectResponse
    {
        return redirect()->to(route('customers.show', $customer).'#contacts')->with('status', $message);
    }
}
