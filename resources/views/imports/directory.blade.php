@use('App\Directory\Directory')
@use('App\Suite\CallState')
<x-app-layout :title="__('imports.directory.title')">
    <x-page-header :title="__('imports.directory.title')" :subtitle="__('imports.directory.intro')" />
    <x-error-summary />
    <form method="GET" action="{{ route('imports.directory') }}" class="card card-body mb-6 flex flex-wrap items-start gap-3" role="search">
        <x-field name="q" type="search" :label="__('imports.directory.label')" :value="$q" :hint="__('imports.directory.hint', ['max' => Directory::LIMIT])" maxlength="100" autocomplete="off" class="min-w-64 flex-1" />
        <button type="submit" class="btn btn-primary sm:mt-6">{{ __('imports.directory.search') }}</button>
    </form>
    <div class="space-y-6">
        @foreach ($results as $result)
            <section class="card" data-directory-app="{{ $result->app }}" aria-label="{{ $result->appName }}">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <h2>{{ $result->appName }}</h2>
                    @if ($result->entries !== [])
                        <label class="flex items-center gap-2 text-sm" hidden><input type="checkbox" class="h-4 w-4" form="choose-{{ $loop->index }}" data-choose-all="chosen[]"> {{ __('customers.states.all') }}</label>
                    @endif
                </div>
                @if ($result->state !== CallState::Ok)
                    <p class="px-5 py-4 text-sm">
                        <span aria-hidden="true">⚠</span>
                        @if ($result->state === CallState::SignIn)
                            {{ $result->appName }} {{ __('customers.records.states.sign_in') }}
                            <a href="{{ route('oidc.login', ['next' => route('imports.directory', ['q' => $q], false)]) }}">{{ __('customers.records.sign_in') }}</a>
                        @else
                            {{ __('customers.records.states.'.$result->state->value) }}
                        @endif
                    </p>
                @elseif ($result->entries === [])
                    <p class="px-5 py-4 text-sm text-slate-600">{{ __('imports.directory.none') }}</p>
                @else
                    <form method="POST" action="{{ route('imports.choose') }}" id="choose-{{ $loop->index }}">
                        @csrf
                        <input type="hidden" name="q" value="{{ $q }}">
                        <input type="hidden" name="app" value="{{ $result->app }}">
                        <fieldset>
                            <legend class="sr-only">{{ __('imports.directory.choose_in', ['app' => $result->appName]) }}</legend>
                            <ul class="divide-y divide-slate-100">
                                @foreach ($result->entries as $entry)
                                    <li>
                                        <label class="flex items-start gap-3 px-5 py-3 text-sm hover:bg-slate-50">
                                            <input type="checkbox" name="chosen[]" value="{{ $entry->id }}" class="mt-0.5 h-4 w-4 shrink-0">
                                            <span class="min-w-0 wrap-anywhere"><span class="font-medium">{{ $entry->name }}</span>@if ($entry->meta() !== '')<br><span class="text-slate-600">{{ $entry->meta() }}</span>@endif</span>
                                        </label>
                                    </li>
                                @endforeach
                            </ul>
                        </fieldset>
                        <div class="border-t border-slate-200 px-5 py-4">
                            @if (count($result->entries) >= Directory::LIMIT)<p class="mb-3 text-sm text-slate-600">{{ __('imports.directory.full', ['max' => Directory::LIMIT]) }}</p>@endif
                            <button type="submit" class="btn btn-primary">{{ __('imports.directory.submit') }}</button>
                        </div>
                    </form>
                @endif
            </section>
        @endforeach
    </div>
</x-app-layout>
