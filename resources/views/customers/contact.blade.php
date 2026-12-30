@php($editing = $contact->exists)
@php($title = $editing ? __('customers.contacts.edit') : __('customers.contacts.add'))
<x-app-layout :title="$title">
    <x-page-header :title="$title" :subtitle="$customer->name" />
    <x-error-summary />
    <form method="POST" action="{{ $editing ? route('customers.contacts.update', [$customer, $contact]) : route('customers.contacts.store', $customer) }}" class="card card-body max-w-2xl space-y-4" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <x-field name="name" :label="__('customers.fields.name')" :value="$contact->name" required maxlength="150" autocomplete="off" />
        <x-field name="title" :label="__('customers.fields.title')" :value="$contact->title" maxlength="100" autocomplete="off" />
        <x-field name="email" type="email" :label="__('customers.fields.email')" :value="$contact->email" maxlength="255" autocomplete="off" />
        <x-field name="phone" type="tel" :label="__('customers.fields.phone')" :value="$contact->phone" maxlength="50" autocomplete="off" />
        @if ($editing && $contact->is_primary)
            <p class="text-sm text-slate-600">{{ __('customers.contacts.main_only') }}</p>
        @else
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="is_primary" value="1" class="mt-0.5 h-4 w-4" @checked(old('is_primary'))>
                <span><span class="font-medium">{{ __('customers.contacts.main') }}</span><br><span class="text-slate-600">{{ __('customers.contacts.main_hint') }}</span></span>
            </label>
        @endif
        <div class="flex gap-2">
            <button type="submit" class="btn btn-primary">{{ __('app.save') }}</button>
            <a href="{{ route('customers.show', $customer) }}#contacts" class="btn btn-secondary">{{ __('app.cancel') }}</a>
        </div>
    </form>
    @if ($editing)
        <form method="POST" action="{{ route('customers.contacts.destroy', [$customer, $contact]) }}" class="mt-4" data-confirm="{{ __('customers.contacts.remove_confirm') }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">{{ __('customers.contacts.remove') }}</button>
        </form>
    @endif
</x-app-layout>
