@php($canEdit = auth()->user()->canEdit())
<x-app-layout :title="__('app.nav.customers')">
    <x-page-header :title="__('customers.title')" :subtitle="trans_choice('customers.count', $customers->total(), ['count' => $customers->total()])">
        <x-slot:actions>
            <a href="{{ route('project-references', request()->query()) }}" class="btn btn-secondary">{{ __('references.title') }}</a>
            @if ($canEdit)
                <a href="{{ route('customers.export', request()->query()) }}" class="btn btn-secondary" title="{{ __('customers.export_hint') }}">{{ __('customers.export') }}</a>
                <a href="{{ route('customers.create') }}" class="btn btn-primary"><span aria-hidden="true">+</span> {{ __('customers.new') }}</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-customer-filter :filter="$filter" :categories="$categories" :all-tags="$allTags" :action="route('customers.index')" />

    <div class="card overflow-hidden">
        @if ($customers->isEmpty())
            <div class="px-5 py-10 text-center">
                <p class="font-medium">{{ $filter->used() ? __('customers.none_found') : __('customers.empty') }}</p>
                @if ($canEdit && ! $filter->used())
                    <div class="mt-4 flex flex-wrap justify-center gap-2">
                        <a href="{{ route('imports.index') }}" class="btn btn-secondary">{{ __('imports.title') }}</a>
                        <a href="{{ route('customers.create') }}" class="btn btn-primary">{{ __('customers.new') }}</a>
                    </div>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <caption class="sr-only">{{ __('customers.title') }}</caption>
                    <thead>
                    <tr>
                        <th scope="col">{{ __('customers.fields.name') }}</th>
                        <th scope="col" class="hidden sm:table-cell">{{ __('customers.fields.contact_name') }}</th>
                        <th scope="col" class="hidden lg:table-cell">{{ __('customers.fields.email') }}</th>
                        <th scope="col" class="hidden xl:table-cell">{{ __('customers.fields.phone') }}</th>
                        <th scope="col" class="hidden md:table-cell">{{ __('customers.fields.customer_number') }}</th>
                        <th scope="col" class="hidden sm:table-cell">{{ __('customers.fields.state') }}</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach ($customers as $customer)
                        <tr>
                            <td>
                                <a href="{{ route('customers.show', $customer) }}" class="font-medium wrap-anywhere">{{ $customer->name }}</a>
                                <div class="mt-1 flex flex-wrap items-center gap-1 text-xs text-slate-600">
                                    <span>{{ $customer->business_id ?: $customer->kind->label() }}</span>
                                    <x-category-badge :category="$customer->category" />
                                    @foreach ($customer->tags as $tag)
                                        <span class="badge text-slate-700 ring-slate-300">{{ $tag->name }}</span>
                                    @endforeach
                                </div>
                                @if ($customer->isArchived())<div class="mt-1 sm:hidden"><x-customer-state :customer="$customer" /></div>@endif
                            </td>
                            <td class="hidden sm:table-cell">{{ $customer->mainContact?->name ?? '–' }}</td>
                            <td class="hidden wrap-break-word lg:table-cell">{{ $customer->email ?? '–' }}</td>
                            <td class="hidden whitespace-nowrap xl:table-cell">{{ $customer->phone ?? '–' }}</td>
                            <td class="hidden md:table-cell">{{ $customer->customer_number ?? '–' }}</td>
                            <td class="hidden sm:table-cell"><x-customer-state :customer="$customer" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    {{ $customers->links('components.pagination') }}
</x-app-layout>
