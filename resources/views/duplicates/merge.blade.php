@php
    $shown = fn ($c, $field) => match ($field) {
        'kind' => $c->kind->label(),
        'category_id' => $c->category?->name,
        default => $c->getAttribute($field),
    };
@endphp
<x-app-layout :title="__('duplicates.merge.title')">
    <x-page-header :title="__('duplicates.merge.title')" :subtitle="__('duplicates.merge.subtitle', ['other' => $other->name.' ('.$other->id.')', 'name' => $customer->name.' ('.$customer->id.')'])">
        <x-slot:actions><a href="{{ route('duplicates.compare', [$other, $customer]) }}" class="btn btn-secondary">{{ __('duplicates.merge.swap') }}</a></x-slot:actions>
    </x-page-header>
    <x-error-summary />
    <form method="POST" action="{{ route('duplicates.merge', [$customer, $other]) }}" class="space-y-6">
        @csrf
        <section class="card" aria-labelledby="choose-heading">
            <h2 id="choose-heading" class="border-b border-slate-200 px-5 py-4">{{ __('duplicates.merge.choose') }}</h2>
            <div class="grid gap-x-6 gap-y-2 border-b border-slate-200 px-5 py-4 text-sm sm:grid-cols-[10rem_1fr_1fr]">
                <span class="hidden sm:block"></span>
                @foreach ([[$customer, 'remains'], [$other, 'goes']] as [$c, $label])
                    <div class="min-w-0 wrap-anywhere">
                        <p class="text-xs font-semibold text-slate-600 uppercase">{{ __('duplicates.merge.'.$label) }}</p>
                        <p class="font-medium">{{ $c->name }} <span class="font-normal text-slate-600">({{ $c->id }})</span></p>
                        <p class="text-slate-600">{{ trans_choice('customers.delete.contacts', $c->contacts->count(), ['count' => $c->contacts->count()]) }}, {{ trans_choice('customers.delete.activities', $c->activities_count, ['count' => $c->activities_count]) }}</p>
                    </div>
                @endforeach
            </div>
            @if ($differences === [])
                <p class="px-5 py-6 text-sm text-slate-600">{{ __('duplicates.merge.nothing_differs') }}</p>
            @endif
            <div class="divide-y divide-slate-100">
                @foreach ($differences as $field => $suggestOther)
                    @php($choice = old('take.'.$field, $suggestOther ? 'other' : 'own'))
                    <fieldset class="px-5 py-3 text-sm">
                        <legend class="float-left mb-1 w-full font-medium text-slate-600 sm:w-40 sm:pt-2">{{ __('customers.fields.'.$field) }}</legend>
                        <div class="grid gap-2 sm:ml-46 sm:grid-cols-2 sm:gap-6">
                            @foreach (['own' => $customer, 'other' => $other] as $value => $c)
                                <label class="flex min-w-0 items-start gap-2 rounded-lg border border-slate-200 p-2 has-checked:border-brand-600 has-checked:bg-brand-50">
                                    <input type="radio" name="take[{{ $field }}]" value="{{ $value }}" class="mt-0.5 h-4 w-4 shrink-0" @checked($choice === $value)>
                                    @if (($shown($c, $field) ?? '') === '')
                                        <span class="text-slate-600 italic">{{ __('duplicates.merge.empty_value') }}</span>
                                    @else
                                        <span class="min-w-0 whitespace-pre-line wrap-anywhere">{{ $shown($c, $field) }}</span>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
        </section>
        <section class="card card-body space-y-4 text-sm" aria-labelledby="happens-heading">
            <h2 id="happens-heading">{{ __('duplicates.merge.happens') }}</h2>
            <ul class="list-disc space-y-1 pl-5">
                <li>{{ __('duplicates.merge.moves', ['other' => $other->name, 'name' => $customer->name]) }}</li>
                <li>{{ __('duplicates.merge.kept', ['other' => $other->name]) }}</li>
                <li>{{ __('duplicates.merge.links') }}</li>
                <li class="font-medium">{{ __('duplicates.merge.no_undo') }}</li>
            </ul>
            <label class="flex items-start gap-2">
                <input type="checkbox" name="confirmed" value="1" class="mt-0.5 h-4 w-4" required @error('confirmed') aria-invalid="true" @enderror>
                <span>{{ __('duplicates.merge.confirm') }}</span>
            </label>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary">{{ __('duplicates.merge.submit') }}</button>
                <a href="{{ route('duplicates') }}" class="btn btn-secondary">{{ __('app.cancel') }}</a>
            </div>
        </section>
    </form>
</x-app-layout>
