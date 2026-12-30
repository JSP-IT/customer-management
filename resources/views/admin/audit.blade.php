@use('App\Support\Format')
<x-app-layout :title="__('app.nav.audit')">
    <x-page-header :title="__('admin.audit.title')" :subtitle="__('admin.audit.subtitle')" />
    @if ($customerId !== null)
        <p class="mb-4 text-sm">{{ __('admin.audit.only', ['id' => $customerId]) }} <a href="{{ route('audit') }}">{{ __('admin.audit.all') }}</a></p>
    @endif
    <div class="card overflow-hidden">
        @if ($events->isEmpty())
            <p class="px-5 py-10 text-center font-medium">{{ __('admin.audit.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <caption class="sr-only">{{ __('admin.audit.title') }}</caption>
                    <thead>
                    <tr>
                        <th scope="col">{{ __('admin.audit.time') }}</th>
                        <th scope="col">{{ __('admin.audit.what') }}</th>
                        <th scope="col">{{ __('admin.audit.customer') }}</th>
                        <th scope="col">{{ __('admin.audit.who') }}</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach ($events as $event)
                        <tr>
                            <td class="sm:whitespace-nowrap"><time datetime="{{ $event->happened_at->toIso8601String() }}">{{ Format::dateTime($event->happened_at) }}</time></td>
                            <td>
                                {{ $event->event->label() }}
                                @if ($event->fields || $event->other_id || $event->count !== null)
                                    <div class="text-xs text-slate-600">
                                        {{ implode(' · ', array_filter([$event->fieldNames(), $event->other_id ? __('admin.audit.other', ['id' => $event->other_id]) : '', $event->count !== null ? trans_choice('admin.audit.count', $event->count, ['count' => $event->count]) : ''])) }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                @if ($event->customer)
                                    <a href="{{ route('customers.show', $event->customer) }}" class="wrap-anywhere">{{ $event->customer->name }}</a>
                                @elseif ($event->customer_id)
                                    <span class="text-slate-600">{{ __('admin.audit.gone', ['id' => $event->customer_id]) }}</span>
                                @else
                                    –
                                @endif
                            </td>
                            <td>{{ $event->user?->name ?? __('admin.audit.nobody') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    {{ $events->links('components.pagination') }}
</x-app-layout>
