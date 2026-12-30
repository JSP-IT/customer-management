<x-app-layout :title="__('references.title')">
    <x-page-header :title="__('references.title')" :subtitle="__('references.subtitle')" />
    <x-customer-filter :filter="$filter" :categories="$categories" :all-tags="$allTags" :action="route('project-references')" />
    <p class="mb-4 text-sm text-slate-600">{{ __('references.only') }}</p>
    @if ($customers->isEmpty())
        <div class="card px-5 py-10 text-center"><p class="font-medium">{{ __('customers.none_found') }}</p></div>
    @else
        <form method="POST" action="{{ route('project-references.download', request()->query()) }}">
            @csrf
            <section class="card" aria-labelledby="choose-heading">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <h2 id="choose-heading">{{ __('references.choose') }}</h2>
                    <label class="flex items-center gap-2 text-sm" hidden><input type="checkbox" class="h-4 w-4" data-choose-all="customers[]"> {{ __('customers.states.all') }}</label>
                </div>
                <ul class="grid gap-x-6 px-5 py-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($customers as $customer)
                        <li><label class="flex items-start gap-2 py-1.5 text-sm wrap-anywhere"><input type="checkbox" name="customers[]" value="{{ $customer->id }}" class="mt-0.5 h-4 w-4 shrink-0"> {{ $customer->name }}</label></li>
                    @endforeach
                </ul>
            </section>
            @if ($total > $customers->count())
                <p class="mt-3 text-sm text-slate-600">{{ __('references.shown', ['shown' => $customers->count(), 'total' => $total]) }}</p>
            @endif
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">{{ __('references.save_chosen') }}</button>
                <button type="submit" name="all" value="1" class="btn btn-secondary">{{ __('references.save_all', ['count' => $total]) }}</button>
            </div>
        </form>
    @endif
</x-app-layout>
