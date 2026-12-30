@use('App\Support\Format')
@php($canEdit = auth()->user()->canEdit())
<x-app-layout :title="__('app.nav.dashboard')">
    <x-page-header :title="__('dashboard.title')" :subtitle="$organization ?: __('dashboard.subtitle')">
        @if ($canEdit)
            <x-slot:actions>
                <a href="{{ route('imports.index') }}" class="btn btn-secondary">{{ __('imports.title') }}</a>
                <a href="{{ route('customers.create') }}" class="btn btn-primary"><span aria-hidden="true">+</span> {{ __('customers.new') }}</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($unfinished > 0)
        <div class="alert-info alert mb-5" role="note">
            {{ trans_choice('dashboard.unfinished', $unfinished, ['count' => $unfinished]) }}
            <a href="{{ route('imports.index') }}">{{ __('dashboard.unfinished_link') }}</a>
        </div>
    @endif

    <section aria-labelledby="stats-heading" class="mb-8">
        <h2 id="stats-heading" class="sr-only">{{ __('dashboard.summary') }}</h2>
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <a href="{{ route('customers.index') }}" class="card stat">
                <span class="text-sm text-slate-600">{{ __('dashboard.stats.active') }}</span>
                <span class="text-3xl font-semibold text-slate-900">{{ $counts['active'] }}</span>
            </a>
            <div class="card stat">
                <span class="text-sm text-slate-600">{{ __('dashboard.stats.new', ['days' => \App\Http\Controllers\DashboardController::NEW_DAYS]) }}</span>
                <span class="text-3xl font-semibold text-slate-900">{{ $counts['new'] }}</span>
            </div>
            @if ($canEdit)
                <a href="{{ route('duplicates') }}" class="card stat">
                    <span class="text-sm text-slate-600">{{ __('dashboard.stats.duplicates') }}</span>
                    <span class="text-3xl font-semibold text-slate-900">{{ $counts['duplicates'] }}</span>
                </a>
            @else
                <div class="card stat">
                    <span class="text-sm text-slate-600">{{ __('dashboard.stats.duplicates') }}</span>
                    <span class="text-3xl font-semibold text-slate-900">{{ $counts['duplicates'] }}</span>
                </div>
            @endif
            <a href="{{ route('customers.index', ['state' => 'archived']) }}" class="card stat">
                <span class="text-sm text-slate-600">{{ __('dashboard.stats.archived') }}</span>
                <span class="text-3xl font-semibold text-slate-900">{{ $counts['archived'] }}</span>
            </a>
        </div>
    </section>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="card xl:col-span-2" aria-labelledby="activities-heading">
            <h2 id="activities-heading" class="border-b border-slate-200 px-5 py-4">{{ __('dashboard.activities') }}</h2>
            @if ($activities->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-600">{{ __('dashboard.activities_empty') }}</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($activities as $activity)
                        <li class="px-5 py-3 text-sm">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                                <a href="{{ route('customers.show', $activity->customer) }}#activities" class="font-medium">{{ $activity->customer->name }}</a>
                                <span class="text-slate-600">{{ $activity->kind->label() }} · <time datetime="{{ Format::iso($activity->happened_on) }}">{{ Format::date($activity->happened_on) }}</time>@if ($activity->creator) · {{ $activity->creator->name }}@endif</span>
                            </div>
                            <p class="mt-1 line-clamp-2 wrap-anywhere text-slate-700">{{ $activity->body }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card" aria-labelledby="recent-heading">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <h2 id="recent-heading">{{ __('dashboard.recent') }}</h2>
                <a href="{{ route('customers.index') }}" class="text-sm">{{ __('dashboard.all') }}</a>
            </div>
            @if ($recent->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-600">{{ $canEdit ? __('dashboard.start') : __('dashboard.recent_empty') }}</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($recent as $customer)
                        <li class="px-5 py-3 text-sm">
                            <div class="flex items-start justify-between gap-3">
                                <a href="{{ route('customers.show', $customer) }}" class="font-medium wrap-anywhere">{{ $customer->name }}</a>
                                <time datetime="{{ Format::iso($customer->created_at) }}" class="whitespace-nowrap text-slate-600">{{ Format::date($customer->created_at) }}</time>
                            </div>
                            @if ($customer->mainContact)<p class="text-slate-600">{{ $customer->mainContact->name }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-app-layout>
