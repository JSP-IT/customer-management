@use('App\Http\Controllers\ImportController')
@use('App\Import\Importer')
<x-app-layout :title="__('imports.preview.title')">
    <x-page-header :title="__('imports.preview.title')" :subtitle="Importer::source($import).' · '.$import->title">
        <x-slot:actions><x-import-remove :import="$import" :label="__('imports.preview.cancel')" :confirm="__('imports.preview.cancel_confirm')" /></x-slot:actions>
    </x-page-header>
    <x-error-summary />
    <p class="mb-4 text-sm text-slate-600">{{ __('imports.preview.intro') }}</p>
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('imports.preview.title') }}">
        @foreach (ImportController::SHOW as $choice)
            <a href="{{ route('imports.show', [$import, 'show' => $choice]) }}" class="btn btn-sm {{ $show === $choice ? 'btn-primary' : 'btn-secondary' }}" @if ($show === $choice) aria-current="page" @endif>{{ __('imports.preview.show.'.$choice, ['count' => $counts[$choice]]) }}</a>
        @endforeach
    </nav>
    <form method="POST" action="{{ route('imports.rows', $import) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="show" value="{{ $show }}">
        <input type="hidden" name="page" value="{{ $rows->currentPage() }}">
        <div class="card overflow-hidden">
            @if ($rows->isEmpty())
                <p class="px-5 py-10 text-center font-medium">{{ __('imports.preview.empty') }}</p>
            @else
                <ul class="divide-y divide-slate-200">
                    @foreach ($rows as $row)
                        @php($d = $row->details)
                        <li class="grid gap-x-6 gap-y-2 px-5 py-4 text-sm md:grid-cols-[1fr_1fr_14rem]" data-row="{{ $row->number }}">
                            <div class="min-w-0 wrap-anywhere">
                                <p><span class="text-slate-600">{{ $row->number }}.</span> <span class="font-medium">{{ $row->name() ?: '–' }}</span></p>
                                <p class="text-slate-600">{{ implode(' · ', array_filter([$d['business_id'] ?? '', $d['customer_number'] ?? '', $d['email'] ?? '', $d['contact_name'] ?? ''])) }}</p>
                            </div>
                            <div class="min-w-0 space-y-1 wrap-anywhere">
                                @if ($row->match)
                                    <p><span aria-hidden="true">≈</span> {{ $row->match_reason === 'reference' ? __('imports.preview.already') : __('imports.preview.similar_to', ['reason' => __('duplicates.reasons.'.$row->match_reason)]) }} <a href="{{ route('customers.show', $row->match) }}">{{ $row->match->name }}</a></p>
                                @elseif ($row->same_as_row !== null)
                                    <p><span aria-hidden="true">≈</span> {{ __('imports.preview.same_as_row', ['row' => $row->same_as_row]) }}</p>
                                @elseif ($row->errors === '')
                                    <p>{{ __('imports.preview.new_one') }}</p>
                                @endif
                                <x-import-issues :row="$row" />
                            </div>
                            <div>
                                @if (count($row->choices()) > 1)
                                    <select name="actions[{{ $row->id }}]" class="input" aria-label="{{ __('imports.preview.action_for', ['name' => $row->name()]) }}">
                                        @foreach ($row->choices() as $choice)
                                            <option value="{{ $choice }}" @selected($row->action === $choice)>{{ __('imports.actions.'.$choice) }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <p class="text-slate-600">{{ __('imports.actions.skip') }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <button type="submit" name="continue" value="1" class="btn btn-primary">{{ __('imports.preview.continue') }}</button>
            @if ($rows->hasPages())<button type="submit" class="btn btn-secondary">{{ __('imports.preview.save') }}</button>@endif
        </div>
    </form>
    {{ $rows->links('components.pagination') }}
</x-app-layout>
