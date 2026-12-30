@use('App\Import\Comparison')
@use('App\Import\Importer')
<x-app-layout :title="__('imports.result.title')">
    <x-page-header :title="__('imports.result.title')" :subtitle="Importer::source($import).' · '.$import->title">
        <x-slot:actions><x-import-remove :import="$import" :label="__('imports.result.remove')" :confirm="__('imports.result.remove_confirm')" /></x-slot:actions>
    </x-page-header>
    <dl class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
        @foreach ($counts as $what => $count)
            <div class="card stat flex-col-reverse!"><dd class="text-3xl font-semibold text-slate-900">{{ $count }}</dd><dt class="text-sm text-slate-600">{{ __('imports.result.'.$what) }}</dt></div>
        @endforeach
    </dl>
    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="table">
                <caption class="sr-only">{{ __('imports.result.title') }}</caption>
                <thead>
                <tr>
                    <th scope="col">{{ __('imports.preview.customer') }}</th>
                    <th scope="col">{{ __('imports.result.outcome') }}</th>
                    <th scope="col" class="hidden sm:table-cell">{{ __('imports.result.here') }}</th>
                    <th scope="col" class="hidden md:table-cell">{{ __('imports.result.differences') }}</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @foreach ($rows as $row)
                    @php($customer = $row->customer)
                    @php($differences = $row->outcome === 'skipped' ? [] : Comparison::differences($row))
                    <tr>
                        <td class="wrap-anywhere"><span class="text-slate-600">{{ $row->number }}.</span> {{ $row->name() ?: '–' }}</td>
                        <td>
                            @if ($row->errors !== '')
                                {{ __('imports.result.failed') }}
                                <div class="text-xs"><x-import-issues :row="$row" /></div>
                            @else
                                {{ __('imports.outcomes.'.$row->outcome) }}
                            @endif
                        </td>
                        <td class="hidden wrap-anywhere sm:table-cell">
                            @if ($customer)<a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>@elseif ($row->outcome !== 'skipped')<span class="text-slate-600">{{ __('imports.result.deleted') }}</span>@else – @endif
                        </td>
                        <td class="hidden md:table-cell">
                            @if ($row->outcome === 'skipped' || ! $customer) –
                            @elseif ($differences === []) {{ __('imports.result.same') }}
                            @else {{ implode(', ', array_map(fn ($f) => __('customers.fields.'.$f), $differences)) }}
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    {{ $rows->links('components.pagination') }}
</x-app-layout>
