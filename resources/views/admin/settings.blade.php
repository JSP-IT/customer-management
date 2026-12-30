<x-app-layout :title="__('app.nav.settings')">
    <x-page-header :title="__('admin.settings.title')" />
    @if (\App\Support\IsolatedMode::on())
        <div class="alert-info alert mb-6" role="note" data-isolated-notice>
            <p>{{ __('app.isolated.notice') }}</p>
            @if (\App\Support\IsolatedMode::ignored() !== [])
                <p class="mt-1">{{ __('app.isolated.ignored', ['names' => implode(', ', \App\Support\IsolatedMode::ignored())]) }}</p>
            @endif
        </div>
    @endif
    <x-error-summary />
    <div class="max-w-2xl">
        <form method="POST" action="{{ route('settings.update') }}" class="card card-body space-y-4" novalidate>
            @csrf
            @method('PUT')
            <h2>{{ __('admin.settings.general') }}</h2>
            <x-field name="organization_name" :label="__('admin.settings.organization_name')" :value="$settings->organization_name" maxlength="200" />
            <button type="submit" class="btn btn-primary">{{ __('app.save') }}</button>
        </form>
    </div>
</x-app-layout>
