<x-app-layout :title="__('customers.delete.open')">
    <x-page-header :title="__('customers.delete.title', ['name' => $customer->name])" />
    <x-error-summary />
    <form method="POST" action="{{ route('customers.destroy', $customer) }}" class="card card-body max-w-2xl space-y-4 text-sm" novalidate>
        @csrf
        @method('DELETE')
        <p>{{ __('customers.delete.intro') }}</p>
        <div>
            <p class="font-medium">{{ __('customers.delete.what') }}</p>
            <ul class="mt-1 list-disc pl-5">
                <li>{{ __('customers.delete.self') }}</li>
                @foreach (['contacts', 'activities', 'references', 'merged'] as $part)
                    @php($count = $customer->getAttribute($part.'_count'))
                    @if ($count > 0)<li>{{ trans_choice('customers.delete.'.$part, $count, ['count' => $count]) }}</li>@endif
                @endforeach
            </ul>
        </div>
        <p>{{ __('customers.delete.stays', ['id' => $customer->id]) }}</p>
        <p>{{ __('customers.delete.elsewhere') }}</p>
        <x-field name="confirm_name" :label="__('customers.delete.type_name', ['name' => $customer->name])" required autocomplete="off" />
        <label class="flex items-start gap-2">
            <input type="checkbox" name="understood" value="1" class="mt-0.5 h-4 w-4" @error('understood') aria-invalid="true" @enderror>
            <span>{{ __('customers.delete.understood') }}</span>
        </label>
        <div class="flex gap-2">
            <button type="submit" class="btn btn-danger">{{ __('customers.delete.open') }}</button>
            <a href="{{ route('customers.show', $customer) }}" class="btn btn-secondary">{{ __('customers.delete.back') }}</a>
        </div>
    </form>
</x-app-layout>
