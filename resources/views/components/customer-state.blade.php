@props(['customer'])
@if ($customer->isArchived())
    <span class="badge bg-slate-100 text-slate-800 ring-slate-300">{{ __('customers.states.archived') }}</span>
@else
    <span class="badge bg-emerald-50 text-emerald-800 ring-emerald-200">{{ __('customers.states.active') }}</span>
@endif
