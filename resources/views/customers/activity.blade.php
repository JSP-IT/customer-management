<x-app-layout :title="__('customers.activities.edit')">
    <x-page-header :title="__('customers.activities.edit')" :subtitle="$customer->name" />
    <x-error-summary />
    <form method="POST" action="{{ route('customers.activities.update', [$customer, $activity]) }}" class="card card-body max-w-2xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        <x-activity-fields :activity="$activity" />
        <div class="flex gap-2">
            <button type="submit" class="btn btn-primary">{{ __('app.save') }}</button>
            <a href="{{ route('customers.show', $customer) }}#activities" class="btn btn-secondary">{{ __('app.cancel') }}</a>
        </div>
    </form>
    <form method="POST" action="{{ route('customers.activities.destroy', [$customer, $activity]) }}" class="mt-4" data-confirm="{{ __('customers.activities.remove_confirm') }}">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger">{{ __('customers.activities.remove') }}</button>
    </form>
</x-app-layout>
