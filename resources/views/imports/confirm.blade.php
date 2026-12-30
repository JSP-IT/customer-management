@use('App\Import\Importer')
<x-app-layout :title="__('imports.confirm.title')">
    <x-page-header :title="__('imports.confirm.title')" :subtitle="Importer::source($import).' · '.$import->title" />
    <div class="card card-body max-w-2xl space-y-4 text-sm">
        <ul class="list-disc space-y-1 pl-5 text-base">
            @foreach (['create' => $create, 'complete' => $complete, 'skip' => $skip] as $what => $count)
                @if ($count > 0 || $what === 'create')<li>{{ trans_choice('imports.confirm.'.$what, $count, ['count' => $count]) }}</li>@endif
            @endforeach
        </ul>
        @if ($similar > 0)
            <p class="alert-warning alert">{{ trans_choice('imports.confirm.similar', $similar, ['count' => $similar]) }}</p>
        @endif
        <p class="text-slate-600">{{ __('imports.confirm.source') }}</p>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('imports.run', $import) }}">
                @csrf
                <button type="submit" class="btn btn-primary" @disabled($create + $complete === 0)>{{ __('imports.confirm.submit') }}</button>
            </form>
            <a href="{{ route('imports.show', $import) }}" class="btn btn-secondary">{{ __('imports.confirm.back') }}</a>
        </div>
    </div>
</x-app-layout>
