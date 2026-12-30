<x-app-layout :title="__('app.nav.duplicates')">
    <x-page-header :title="__('duplicates.title')" :subtitle="__('duplicates.subtitle')" />
    @if ($groups === [])
        <div class="card px-5 py-10 text-center"><p class="font-medium">{{ __('duplicates.empty') }}</p></div>
    @endif
    @if (count($groups) >= \App\Customers\Duplicates::MAX_GROUPS)
        <p class="mb-4 text-sm text-slate-600">{{ __('duplicates.most', ['count' => count($groups)]) }}</p>
    @endif
    <div class="space-y-4">
        @foreach ($groups as $group)
            @php($first = $group->customers->first())
            <section class="card" aria-label="{{ $group->customers->pluck('name')->unique()->implode(', ') }}">
                <h2 class="border-b border-slate-200 px-5 py-3 text-sm">{{ __('duplicates.same', ['what' => implode(', ', array_map(fn ($r) => __('duplicates.reasons.'.$r), $group->reasons))]) }}</h2>
                <ul class="divide-y divide-slate-100">
                    @foreach ($group->customers as $customer)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                            <div class="min-w-0 wrap-anywhere">
                                <a href="{{ route('customers.show', $customer) }}" class="font-medium">{{ $customer->name }}</a>
                                @if ($customer->isArchived())<x-customer-state :customer="$customer" />@endif
                                <p class="text-slate-600">{{ implode(' · ', array_filter([$customer->business_id, $customer->customer_number, $customer->email, $customer->mainContact?->name])) ?: '–' }}</p>
                            </div>
                            @if (! $loop->first && \App\Customers\Merge::allowed($first, $customer))
                                <div class="flex flex-wrap gap-2">
                                    <a href="{{ route('duplicates.compare', [$first, $customer]) }}" class="btn btn-primary btn-sm" aria-label="{{ __('duplicates.compare_named', ['name' => $first->name, 'other' => $customer->name]) }}">{{ __('duplicates.compare') }}</a>
                                    <form method="POST" action="{{ route('duplicates.different', [$first, $customer]) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">{{ __('duplicates.different') }}</button>
                                    </form>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-app-layout>
