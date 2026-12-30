@props(['filter', 'categories', 'allTags', 'action'])
@use('App\Enums\CustomerKind')
<form method="GET" action="{{ $action }}" class="card card-body mb-6" role="search">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
        <x-field name="q" type="search" :label="__('customers.filter.search')" :value="$filter->q" :placeholder="__('customers.filter.placeholder')" maxlength="100" class="sm:col-span-2" />
        <x-select name="state" :label="__('customers.filter.state')" :value="$filter->state"
                  :options="collect(\App\Customers\CustomerFilter::STATES)->mapWithKeys(fn ($s) => [$s => __('customers.states.'.$s)])->all()" />
        <x-select name="kind" :label="__('customers.filter.kind')" :value="$filter->kind" :placeholder="__('customers.filter.any')"
                  :options="collect(CustomerKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all()" />
        <x-select name="category" :label="__('customers.filter.category')" :value="$filter->category ?: ''" :placeholder="__('customers.filter.any')"
                  :options="$categories->pluck('name', 'id')->all()" />
        <x-select name="tag" :label="__('customers.filter.tag')" :value="$filter->tag ?: ''" :placeholder="__('customers.filter.any')"
                  :options="$allTags->pluck('name', 'id')->all()" />
    </div>
    <div class="mt-4 flex gap-2">
        <button type="submit" class="btn btn-primary">{{ __('customers.filter.apply') }}</button>
        @if ($filter->used())
            <a href="{{ $action }}" class="btn btn-secondary">{{ __('customers.filter.clear') }}</a>
        @endif
    </div>
</form>
