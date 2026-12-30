@use('App\Http\Controllers\ImportController')
@use('App\Import\CsvFile')
@use('App\Import\ExportFile')
@use('App\Import\Importer')
@use('App\Models\CustomerImport')
@use('App\Support\Format')
<x-app-layout :title="__('app.nav.imports')">
    <x-page-header :title="__('imports.title')" :subtitle="__('imports.subtitle')" />
    <x-error-summary />
    <div class="mb-6 grid gap-6 md:grid-cols-2 xl:grid-cols-3">
        <form method="POST" action="{{ route('imports.csv') }}" enctype="multipart/form-data" class="card card-body flex flex-col gap-4" aria-labelledby="csv-heading">
            @csrf
            <h2 id="csv-heading">{{ __('imports.csv.title') }}</h2>
            <p class="grow text-sm text-slate-600">{{ __('imports.csv.intro', ['mb' => intdiv(CsvFile::MAX_BYTES, 1024 * 1024), 'rows' => CsvFile::MAX_ROWS]) }}</p>
            <x-field name="csv" type="file" :label="__('imports.csv.file')" accept=".csv,.txt,text/csv" required />
            <button type="submit" class="btn btn-primary">{{ __('imports.csv.submit') }}</button>
        </form>
        <form method="POST" action="{{ route('imports.file') }}" enctype="multipart/form-data" class="card card-body flex flex-col gap-4" aria-labelledby="export-heading">
            @csrf
            <h2 id="export-heading">{{ __('imports.export.title') }}</h2>
            <p class="grow text-sm text-slate-600">{{ __('imports.export.intro', ['apps' => \Illuminate\Support\Arr::join(ImportController::exportApps(), ', ', ' '.__('imports.export.or').' '), 'mb' => intdiv(ExportFile::MAX_BYTES, 1024 * 1024), 'rows' => ExportFile::MAX_CUSTOMERS]) }}</p>
            <x-field name="export" type="file" :label="__('imports.export.file')" accept=".json,application/json" required />
            <button type="submit" class="btn btn-primary">{{ __('imports.export.submit') }}</button>
        </form>
        @if ($directory)
            <section class="card card-body flex flex-col gap-4" aria-labelledby="directory-heading">
                <h2 id="directory-heading">{{ __('imports.directory.title') }}</h2>
                <p class="grow text-sm text-slate-600">{{ __('imports.directory.intro') }}</p>
                <a href="{{ route('imports.directory') }}" class="btn btn-primary">{{ __('imports.directory.open') }}</a>
            </section>
        @endif
    </div>
    <section class="card overflow-hidden" aria-labelledby="list-heading">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 id="list-heading">{{ __('imports.list.title') }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ __('imports.list.kept', ['days' => CustomerImport::KEEP_DAYS]) }}</p>
        </div>
        @if ($imports->isEmpty())
            <p class="px-5 py-6 text-sm text-slate-600">{{ __('imports.list.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <caption class="sr-only">{{ __('imports.list.title') }}</caption>
                    <thead>
                    <tr>
                        <th scope="col">{{ __('imports.list.source') }}</th>
                        <th scope="col" class="hidden sm:table-cell">{{ __('imports.list.rows') }}</th>
                        <th scope="col">{{ __('imports.list.status') }}</th>
                        <th scope="col" class="hidden sm:table-cell">{{ __('imports.list.time') }}</th>
                        <th scope="col" class="hidden md:table-cell">{{ __('imports.list.who') }}</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach ($imports as $import)
                        <tr>
                            <td><a href="{{ route('imports.show', $import) }}" class="font-medium wrap-anywhere">{{ $import->title }}</a><div class="text-xs text-slate-600">{{ Importer::source($import) }}</div></td>
                            <td class="hidden sm:table-cell">{{ $import->rows_count ?: '–' }}</td>
                            <td>{{ __('imports.statuses.'.$import->status) }}</td>
                            <td class="hidden whitespace-nowrap sm:table-cell">{{ Format::dateTime($import->created_at) }}</td>
                            <td class="hidden md:table-cell">{{ $import->creator?->name ?? '–' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-app-layout>
