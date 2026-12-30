<?php

namespace App\Http\Controllers;

use App\Customers\BusinessId;
use App\Customers\CustomerFilter;
use App\Customers\CustomerWriter;
use App\Customers\Deletion;
use App\Enums\AuditAction;
use App\Http\Requests\CustomerRequest;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Tag;
use App\Records\CustomerRecords;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public const PER_PAGE = 25;

    /** Rows of the history on the customer's page. */
    public const HISTORY = 30;

    public function index(Request $request): View
    {
        $filter = CustomerFilter::of($request);

        return view('customers.index', [
            'filter' => $filter,
            'customers' => $filter->query()->with(['category', 'tags', 'mainContact'])->paginate(self::PER_PAGE)->withQueryString(),
            ...self::options(),
        ]);
    }

    public function create(): View
    {
        return view('customers.form', ['customer' => new Customer, 'tags' => '', ...self::options()]);
    }

    public function store(CustomerRequest $request, CustomerWriter $writer): RedirectResponse
    {
        $customer = $writer->create($request->customer(), $request->tags(), $request->user());

        return $this->saved($customer, __('customers.created'));
    }

    public function show(Customer $customer): View|RedirectResponse
    {
        if ($customer->merged_into_id !== null) {
            return redirect()->route('customers.show', $customer->merged_into_id)->with('status', __('customers.merged_away', ['name' => $customer->name]));
        }
        $customer->load(['category', 'tags', 'contacts', 'activities.creator', 'references', 'merged', 'creator']);

        return view('customers.show', [
            'customer' => $customer,
            'history' => AuditEvent::query()->with('user')->where('customer_id', $customer->id)->orderByDesc('happened_at')->orderByDesc('id')->limit(self::HISTORY)->get(),
            'records' => CustomerRecords::enabled(),
        ]);
    }

    public function edit(Customer $customer): View
    {
        self::notMerged($customer);

        return view('customers.form', ['customer' => $customer, 'tags' => $customer->tags->pluck('name')->implode(', '), ...self::options()]);
    }

    public function update(CustomerRequest $request, Customer $customer, CustomerWriter $writer): RedirectResponse
    {
        self::notMerged($customer);
        $writer->update($customer, $request->customer(), $request->tags(), $request->user());

        return $this->saved($customer, __('customers.updated'));
    }

    public function archive(Request $request, Customer $customer): RedirectResponse
    {
        self::notMerged($customer);
        if (! $customer->isArchived()) {
            $customer->forceFill(['archived_at' => now()])->save();
            AuditEvent::record(AuditAction::Archived, $request->user(), $customer);
        }

        return redirect()->route('customers.show', $customer)->with('status', __('customers.archived'));
    }

    public function restore(Request $request, Customer $customer): RedirectResponse
    {
        self::notMerged($customer);
        if ($customer->isArchived()) {
            $customer->forceFill(['archived_at' => null])->save();
            AuditEvent::record(AuditAction::Restored, $request->user(), $customer);
        }

        return redirect()->route('customers.show', $customer)->with('status', __('customers.restored'));
    }

    /** What a permanent deletion takes with it, and the form that confirms it. */
    public function confirmDelete(Customer $customer): View
    {
        self::notMerged($customer);

        return view('customers.delete', ['customer' => $customer->loadCount(['contacts', 'activities', 'references', 'merged'])]);
    }

    public function destroy(Request $request, Customer $customer, Deletion $deletion): RedirectResponse
    {
        self::notMerged($customer);
        $typed = trim((string) preg_replace('/\s+/u', ' ', (string) $request->string('confirm_name')));
        if ($typed !== trim((string) preg_replace('/\s+/u', ' ', $customer->name))) {
            throw ValidationException::withMessages(['confirm_name' => __('customers.delete.name_mismatch')]);
        }
        $request->validate(['understood' => ['accepted']], ['understood.accepted' => __('customers.delete.understood_required')]);
        $deletion->run($customer, $request->user());

        return redirect()->route('customers.index')->with('status', __('customers.delete.done'));
    }

    /** The customers of the list's filter as CSV. The headings are recognized when the file is imported. */
    public function export(Request $request): StreamedResponse
    {
        $filter = CustomerFilter::of($request);
        $query = $filter->query()->with(['category', 'tags', 'mainContact']);
        $locale = app()->getLocale();
        AuditEvent::record(AuditAction::Exported, $request->user(), count: (clone $query)->count());

        return response()->streamDownload(function () use ($query, $locale) {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }
            // The byte order mark tells spreadsheets that the file is UTF-8.
            fwrite($handle, "\xEF\xBB\xBF");
            $delimiter = Csv::delimiterFor($locale);
            $heading = fn (string $field) => __('customers.fields.'.$field, [], $locale);
            Csv::write($handle, array_map($heading, ['id', 'kind', 'name', 'business_id', 'customer_number', 'email', 'phone', 'website', 'address', 'billing_address', 'billing_email', 'payment_term_days', 'category', 'tags', 'contact_name', 'contact_title', 'contact_email', 'contact_phone', 'notes', 'state']), $delimiter);
            foreach ($query->lazy(500) as $c) {
                Csv::write($handle, [
                    $c->reference(), $c->kind->label(), $c->name, $c->business_id, $c->customer_number, $c->email, $c->phone, $c->website, $c->address, $c->billing_address, $c->billing_email, $c->payment_term_days,
                    $c->category?->name, $c->tags->pluck('name')->implode(', '), $c->mainContact?->name, $c->mainContact?->title, $c->mainContact?->email, $c->mainContact?->phone, $c->notes,
                    __($c->isArchived() ? 'customers.states.archived' : 'customers.states.active', [], $locale),
                ], $delimiter);
            }
            fclose($handle);
        }, 'customers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The check digit of a Finnish business ID is only a warning: the customer is saved as it is. */
    private function saved(Customer $customer, string $message): RedirectResponse
    {
        $response = redirect()->route('customers.show', $customer)->with('status', $message);

        return BusinessId::looksWrong($customer->business_id) ? $response->with('warning', __('customers.business_id_warning', ['id' => $customer->business_id])) : $response;
    }

    /** @return array<string, mixed> */
    private static function options(): array
    {
        return ['categories' => Category::query()->orderBy('name')->get(), 'allTags' => Tag::query()->orderBy('name')->get()];
    }
}
