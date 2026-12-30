@use('App\Import\Details')
@php($options = collect(array_keys(Details::FIELDS))->mapWithKeys(fn ($f) => [$f => __('customers.fields.'.$f)])->all())
<x-app-layout :title="__('imports.columns.title')">
    <x-page-header :title="__('imports.columns.title')" :subtitle="trans_choice('imports.columns.subtitle', count($csv->rows), ['title' => $import->title, 'count' => count($csv->rows)])" />
    <x-error-summary />
    <p class="mb-4 text-sm text-slate-600">{{ __('imports.columns.intro') }}</p>
    <form method="POST" action="{{ route('imports.columns', $import) }}" id="columns">
        @csrf
        @method('PUT')
        <div class="card overflow-hidden">
            <table class="table">
                <caption class="sr-only">{{ __('imports.columns.title') }}</caption>
                <thead>
                <tr>
                    <th scope="col">{{ __('imports.columns.column') }}</th>
                    <th scope="col" class="hidden sm:table-cell">{{ __('imports.columns.sample') }}</th>
                    <th scope="col">{{ __('imports.columns.detail') }}</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @foreach ($csv->headings as $column => $heading)
                    @php($heading = $heading === '' ? __('imports.columns.unnamed', ['number' => $column + 1]) : \Illuminate\Support\Str::limit($heading, 80))
                    @php($sample = \Illuminate\Support\Str::limit(collect($csv->rows)->take(50)->pluck($column)->first(fn ($v) => $v !== '') ?? '–', 60))
                    @php($chosen = old('columns.'.$column, old('columns') === null ? ($guess[$column] ?? '') : ''))
                    <tr>
                        <th scope="row" class="bg-transparent! text-sm! font-medium! text-slate-900! normal-case! wrap-anywhere">{{ $heading }}<span class="block text-xs font-normal text-slate-600 sm:hidden">{{ $sample }}</span></th>
                        <td class="hidden wrap-anywhere text-slate-600 sm:table-cell">{{ $sample }}</td>
                        <td>
                            <select name="columns[{{ $column }}]" class="input" aria-label="{{ __('imports.columns.detail_for', ['column' => $heading]) }}">
                                <option value="">{{ __('imports.columns.ignore') }}</option>
                                @foreach ($options as $field => $label)
                                    <option value="{{ $field }}" @selected($chosen === $field)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </form>
    <div class="mt-4 flex flex-wrap gap-2">
        <button type="submit" form="columns" class="btn btn-primary">{{ __('imports.columns.submit') }}</button>
        <x-import-remove :import="$import" :label="__('imports.preview.cancel')" :confirm="__('imports.preview.cancel_confirm')" />
    </div>
</x-app-layout>
