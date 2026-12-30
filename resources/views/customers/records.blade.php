<x-app-layout :title="$customer->name">
    <x-page-header :title="__('customers.records.title')" :subtitle="$customer->name">
        <x-slot:actions><a href="{{ route('customers.show', $customer) }}" class="btn btn-secondary">{{ __('customers.records.back') }}</a></x-slot:actions>
    </x-page-header>
    <div class="card card-body">
        @include('customers.records-list')
    </div>
</x-app-layout>
