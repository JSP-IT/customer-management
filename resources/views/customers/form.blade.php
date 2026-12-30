@use('App\Enums\CustomerKind')
@use('App\Models\Customer')
@php($editing = $customer->exists)
@php($max = Customer::LENGTHS)
<x-app-layout :title="$editing ? __('customers.edit') : __('customers.new')">
    <x-page-header :title="$editing ? __('customers.edit') : __('customers.new')" :subtitle="$editing ? $customer->name : null" />
    <x-error-summary />
    <form method="POST" action="{{ $editing ? route('customers.update', $customer) : route('customers.store') }}" class="space-y-6" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <section class="card card-body" aria-labelledby="basics-heading">
            <h2 id="basics-heading" class="mb-4">{{ __('customers.basics') }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <x-field name="name" :label="__('customers.fields.name')" :value="$customer->name" required :maxlength="$max['name']" autocomplete="off" />
                <x-select name="kind" :label="__('customers.fields.kind')" :value="$customer->kind" :options="collect(CustomerKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all()" />
                <x-field name="business_id" :label="__('customers.fields.business_id')" :value="$customer->business_id" :hint="__('customers.hints.business_id')" :maxlength="$max['business_id']" autocomplete="off" />
                <x-field name="customer_number" :label="__('customers.fields.customer_number')" :value="$customer->customer_number" :maxlength="$max['customer_number']" autocomplete="off" />
            </div>
        </section>
        <section class="card card-body" aria-labelledby="contact-heading">
            <h2 id="contact-heading" class="mb-4">{{ __('customers.contact_details') }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <x-field name="email" type="email" :label="__('customers.fields.email')" :value="$customer->email" :maxlength="$max['email']" autocomplete="off" />
                <x-field name="phone" type="tel" :label="__('customers.fields.phone')" :value="$customer->phone" :maxlength="$max['phone']" autocomplete="off" />
                <x-field name="website" type="url" :label="__('customers.fields.website')" :value="$customer->website" placeholder="https://" :maxlength="$max['website']" autocomplete="off" />
                <x-field name="address" type="textarea" rows="3" :label="__('customers.fields.address')" :value="$customer->address" :maxlength="$max['address']" />
            </div>
        </section>
        <section class="card card-body" aria-labelledby="billing-heading">
            <h2 id="billing-heading" class="mb-4">{{ __('customers.billing') }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <x-field name="billing_address" type="textarea" rows="3" :label="__('customers.fields.billing_address')" :value="$customer->billing_address" :hint="__('customers.hints.billing_address')" :maxlength="$max['billing_address']" />
                <div class="space-y-4">
                    <x-field name="billing_email" type="email" :label="__('customers.fields.billing_email')" :value="$customer->billing_email" :maxlength="$max['billing_email']" autocomplete="off" />
                    <x-field name="payment_term_days" type="number" min="0" :max="Customer::MAX_PAYMENT_TERM" :label="__('customers.fields.payment_term_days')" :value="$customer->payment_term_days" :hint="__('customers.hints.payment_term_days')" />
                </div>
            </div>
        </section>
        <section class="card card-body" aria-labelledby="sorting-heading">
            <h2 id="sorting-heading" class="mb-4">{{ __('customers.sorting') }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <x-select name="category_id" :label="__('customers.fields.category')" :value="$customer->category_id" :placeholder="__('customers.no_category')" :options="$categories->pluck('name', 'id')->all()" />
                <x-field name="tags" :label="__('customers.fields.tags')" :value="$tags" maxlength="1000" autocomplete="off"
                         :hint="$allTags->isEmpty() ? __('customers.hints.tags_none') : __('customers.hints.tags', ['tags' => $allTags->take(15)->pluck('name')->implode(', ')])" />
                <x-field name="notes" type="textarea" rows="5" :label="__('customers.fields.notes')" :value="$customer->notes" :hint="__('customers.hints.notes')" :maxlength="$max['notes']" class="md:col-span-2" />
            </div>
        </section>
        <div class="flex gap-2">
            <button type="submit" class="btn btn-primary">{{ __('app.save') }}</button>
            <a href="{{ $editing ? route('customers.show', $customer) : route('customers.index') }}" class="btn btn-secondary">{{ __('app.cancel') }}</a>
        </div>
    </form>
</x-app-layout>
