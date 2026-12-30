@use('App\Customers\BusinessId')
@use('App\Support\Format')
@php($user = auth()->user())
@php($canEdit = $user->canEdit())
<x-app-layout :title="$customer->name">
    <x-page-header :title="$customer->name">
        <x-slot:actions>
            @if ($canEdit)
                <a href="{{ route('customers.edit', $customer) }}" class="btn btn-primary">{{ __('app.edit') }}</a>
                <form method="POST" action="{{ route($customer->isArchived() ? 'customers.restore' : 'customers.archive', $customer) }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary">{{ __($customer->isArchived() ? 'customers.restore' : 'customers.archive') }}</button>
                </form>
            @endif
            @can('admin')
                <a href="{{ route('customers.confirm-delete', $customer) }}" class="btn btn-danger">{{ __('customers.delete.open') }}</a>
            @endcan
        </x-slot:actions>
    </x-page-header>
    <x-error-summary />

    <div class="-mt-3 mb-6 flex flex-wrap items-center gap-2 text-sm text-slate-600">
        <x-customer-state :customer="$customer" />
        <span>{{ $customer->kind->label() }}</span>
        <x-category-badge :category="$customer->category" />
        @foreach ($customer->tags as $tag)
            <a href="{{ route('customers.index', ['tag' => $tag->id]) }}" class="badge text-slate-700 ring-slate-300">{{ $tag->name }}</a>
        @endforeach
    </div>
    @if ($customer->isArchived())
        <p class="alert-warning alert mb-6">{{ __('customers.archived_note', ['date' => Format::date($customer->archived_at)]) }}</p>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-6 xl:col-span-2">
            <section class="card card-body" aria-labelledby="details-heading">
                <h2 id="details-heading" class="mb-4">{{ __('customers.details') }}</h2>
                <dl class="dl-grid wrap-anywhere">
                    <dt>{{ __('customers.fields.business_id') }}</dt>
                    <dd>{{ $customer->business_id ?? '–' }}@if (BusinessId::looksWrong($customer->business_id))<span class="block text-amber-900">⚠ {{ __('customers.business_id_check') }}</span>@endif</dd>
                    <dt>{{ __('customers.fields.customer_number') }}</dt><dd>{{ $customer->customer_number ?? '–' }}</dd>
                    <dt>{{ __('customers.fields.email') }}</dt><dd>@if ($customer->email)<a href="mailto:{{ $customer->email }}">{{ $customer->email }}</a>@else – @endif</dd>
                    <dt>{{ __('customers.fields.phone') }}</dt><dd>@if ($customer->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $customer->phone) }}">{{ $customer->phone }}</a>@else – @endif</dd>
                    <dt>{{ __('customers.fields.website') }}</dt><dd>@if ($customer->website)<a href="{{ $customer->website }}" rel="noopener noreferrer" target="_blank">{{ $customer->website }} <span class="sr-only">{{ __('app.opens_new_tab') }}</span></a>@else – @endif</dd>
                    <dt>{{ __('customers.fields.address') }}</dt><dd class="whitespace-pre-line">{{ $customer->address ?? '–' }}</dd>
                    <dt>{{ __('customers.fields.billing_address') }}</dt><dd class="whitespace-pre-line">{{ $customer->billing_address ?? ($customer->address ? __('customers.billing_same') : '–') }}</dd>
                    <dt>{{ __('customers.fields.billing_email') }}</dt><dd>@if ($customer->billing_email)<a href="mailto:{{ $customer->billing_email }}">{{ $customer->billing_email }}</a>@else – @endif</dd>
                    <dt>{{ __('customers.fields.payment_term') }}</dt><dd>{{ $customer->payment_term_days === null ? '–' : trans_choice('customers.days', $customer->payment_term_days, ['count' => $customer->payment_term_days]) }}</dd>
                    @if ($customer->notes)
                        <dt>{{ __('customers.fields.notes') }}</dt><dd class="whitespace-pre-line">{{ $customer->notes }}</dd>
                    @endif
                </dl>
            </section>

            @if ($records)
                <section class="card card-body" aria-labelledby="records-heading" data-records="{{ route('customers.records', [$customer, 'part' => 1]) }}" data-loading="{{ __('customers.records.loading') }}" data-failed="{{ __('customers.records.failed') }}">
                    <h2 id="records-heading">{{ __('customers.records.title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-slate-600">{{ __('customers.records.intro') }}</p>
                    <div data-records-body aria-live="polite"><a href="{{ route('customers.records', $customer) }}">{{ __('customers.records.show') }}</a></div>
                </section>
            @endif

            <section class="card card-body" id="activities" aria-labelledby="activities-heading">
                <h2 id="activities-heading" class="mb-4">{{ __('customers.activities.title') }}</h2>
                @if ($canEdit)
                    <details class="mb-4 rounded-lg border border-slate-200 p-4" @if ($errors->hasAny(['activity_kind', 'happened_on', 'body'])) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-brand-700">{{ __('customers.activities.new') }}</summary>
                        <form method="POST" action="{{ route('customers.activities.store', $customer) }}" class="mt-4 space-y-4" novalidate>
                            @csrf
                            <x-activity-fields />
                            <button type="submit" class="btn btn-primary">{{ __('customers.activities.add') }}</button>
                        </form>
                    </details>
                @endif
                @if ($customer->activities->isEmpty())
                    <p class="text-sm text-slate-600">{{ __('customers.activities.empty') }}</p>
                @else
                    <ol class="divide-y divide-slate-100">
                        @foreach ($customer->activities as $activity)
                            <li class="py-3 text-sm first:pt-0 last:pb-0">
                                <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                                    <span><span class="font-medium">{{ $activity->kind->label() }}</span> <span class="text-slate-600">· <time datetime="{{ Format::iso($activity->happened_on) }}">{{ Format::date($activity->happened_on) }}</time>@if ($activity->creator) · {{ $activity->creator->name }}@endif</span></span>
                                    @if ($activity->changeableBy($user))
                                        <a href="{{ route('customers.activities.edit', [$customer, $activity]) }}" aria-label="{{ __('customers.activities.edit') }}: {{ $activity->kind->label() }} {{ Format::date($activity->happened_on) }}">{{ __('app.edit') }}</a>
                                    @endif
                                </div>
                                <p class="mt-1 whitespace-pre-line wrap-anywhere text-slate-700">{{ $activity->body }}</p>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>

        <div class="min-w-0 space-y-6">
            <section class="card card-body" id="contacts" aria-labelledby="contacts-heading">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 id="contacts-heading">{{ __('customers.contacts.title') }}</h2>
                    @if ($canEdit)<a href="{{ route('customers.contacts.create', $customer) }}" class="btn btn-secondary btn-sm">{{ __('customers.contacts.add') }}</a>@endif
                </div>
                @if ($customer->contacts->isEmpty())
                    <p class="text-sm text-slate-600">{{ __('customers.contacts.empty') }}</p>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($customer->contacts as $contact)
                            <li class="py-3 text-sm wrap-anywhere first:pt-0 last:pb-0">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="font-medium">{{ $contact->name }} @if ($contact->is_primary && $customer->contacts->count() > 1)<span class="badge bg-brand-50 text-brand-800 ring-brand-100">{{ __('customers.contacts.main') }}</span>@endif</p>
                                    @if ($canEdit)<a href="{{ route('customers.contacts.edit', [$customer, $contact]) }}" aria-label="{{ __('customers.contacts.edit_named', ['name' => $contact->name]) }}">{{ __('app.edit') }}</a>@endif
                                </div>
                                @if ($contact->title)<p class="text-slate-600">{{ $contact->title }}</p>@endif
                                @if ($contact->email)<p><a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a></p>@endif
                                @if ($contact->phone)<p><a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact->phone) }}">{{ $contact->phone }}</a></p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card card-body" id="references" aria-labelledby="references-heading">
                <h2 id="references-heading">{{ __('customers.references.title') }}</h2>
                <p class="mt-1 mb-4 text-sm text-slate-600">{{ __('customers.references.intro') }}</p>
                @if ($customer->references->isEmpty())
                    <p class="text-sm text-slate-600">{{ __('customers.references.empty') }}</p>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($customer->references as $reference)
                            <li class="flex items-start justify-between gap-3 py-3 text-sm wrap-anywhere first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <p class="font-medium">{{ $reference->appName() }}</p>
                                    <p class="text-slate-600">{{ $reference->title }} · <code>{{ $reference->record_id }}</code></p>
                                    @if ($reference->url)<a href="{{ $reference->url }}">{{ __('customers.references.open_named', ['app' => $reference->appName()]) }}</a>@endif
                                </div>
                                @if ($canEdit)
                                    <form method="POST" action="{{ route('customers.references.destroy', [$customer, $reference]) }}" data-confirm="{{ __('customers.references.remove_confirm') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="shrink-0 whitespace-nowrap text-red-700 hover:underline" aria-label="{{ __('customers.references.remove_named', ['name' => $reference->appName().' '.$reference->record_id]) }}">{{ __('customers.references.remove') }}</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($canEdit)
                    <details class="mt-4 rounded-lg border border-slate-200 p-4" @if ($errors->hasAny(['app', 'record_id', 'url'])) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-brand-700">{{ __('customers.references.add') }}</summary>
                        <form method="POST" action="{{ route('customers.references.store', $customer) }}" class="mt-4 space-y-4" novalidate>
                            @csrf
                            <x-field name="app" :label="__('customers.references.system')" :hint="__('customers.references.system_hint')" required maxlength="40" autocomplete="off" />
                            <x-field name="record_id" :label="__('customers.references.id')" required maxlength="80" autocomplete="off" />
                            <x-field name="url" type="url" :label="__('customers.references.url')" placeholder="https://" maxlength="500" autocomplete="off" />
                            <button type="submit" class="btn btn-primary">{{ __('customers.references.add') }}</button>
                        </form>
                    </details>
                @endif
            </section>

            @if ($customer->merged->isNotEmpty())
                <section class="card card-body" aria-labelledby="merged-heading">
                    <h2 id="merged-heading" class="mb-3">{{ __('customers.merged.title') }}</h2>
                    <ul class="space-y-3 text-sm wrap-anywhere">
                        @foreach ($customer->merged as $merged)
                            <li>
                                <p><span class="font-medium">{{ $merged->name }}</span> <span class="text-slate-600">· {{ __('customers.merged.on', ['date' => Format::date($merged->merged_at)]) }}</span></p>
                                <details class="text-slate-700">
                                    <summary class="cursor-pointer">{{ __('customers.merged.details') }}</summary>
                                    <dl class="mt-2 space-y-1">
                                        @foreach (['business_id', 'customer_number', 'email', 'phone', 'website', 'address', 'billing_address', 'billing_email', 'payment_term_days', 'notes'] as $field)
                                            @if (($merged->$field ?? '') !== '')
                                                <div><dt class="inline font-medium">{{ __('customers.fields.'.$field) }}:</dt> <dd class="inline whitespace-pre-line">{{ $merged->$field }}</dd></div>
                                            @endif
                                        @endforeach
                                    </dl>
                                </details>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card card-body" aria-labelledby="history-heading">
                <h2 id="history-heading" class="mb-3">{{ __('customers.history.title') }}</h2>
                <p class="mb-3 text-sm text-slate-600">{{ $customer->creator ? __('customers.added_by', ['date' => Format::date($customer->created_at), 'name' => $customer->creator->name]) : __('customers.added', ['date' => Format::date($customer->created_at)]) }}</p>
                <details class="text-sm">
                    <summary class="cursor-pointer text-brand-700">{{ __('customers.history.latest', ['count' => $history->count()]) }}</summary>
                    <ol class="mt-3 space-y-2">
                        @foreach ($history as $event)
                            <li>
                                <span class="font-medium">{{ $event->event->label() }}</span>
                                @if ($event->fields)<span class="text-slate-600">({{ $event->fieldNames() }})</span>@endif
                                <br><span class="text-slate-600"><time datetime="{{ $event->happened_at->toIso8601String() }}">{{ Format::dateTime($event->happened_at) }}</time>@if ($event->user) · {{ $event->user->name }}@endif</span>
                            </li>
                        @endforeach
                    </ol>
                </details>
            </section>
        </div>
    </div>
</x-app-layout>
