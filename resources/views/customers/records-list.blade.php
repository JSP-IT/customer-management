{{-- One part for each app: its records, or why there are none. An app that fails does not hide the others. --}}
@use('App\Suite\CallState')
@use('App\Support\Format')
<div class="space-y-6">
    @foreach ($results as $result)
        <section data-records-app="{{ $result->app }}">
            <h3 class="font-semibold">{{ $result->appName }}</h3>
            @if ($result->state !== CallState::Ok)
                <p class="alert-warning alert mt-2">
                    @if ($result->state === CallState::SignIn)
                        {{ $result->appName }} {{ __('customers.records.states.sign_in') }}
                        <a href="{{ route('oidc.login', ['next' => route('customers.show', $customer, false)]) }}">{{ __('customers.records.sign_in') }}</a>
                    @else
                        {{ __('customers.records.states.'.$result->state->value) }}
                    @endif
                </p>
            @elseif ($result->items === [])
                <p class="mt-1 text-sm text-slate-600">{{ __('customers.records.none') }}</p>
            @else
                <ul class="mt-2 divide-y divide-slate-100">
                    @foreach ($result->items as $item)
                        <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2 text-sm">
                            <span class="min-w-0 wrap-anywhere"><span class="text-slate-600">{{ __('customers.records.kinds.'.$item['kind']) }}</span> <a href="{{ $item['url'] }}" class="font-medium">{{ $item['title'] }}</a></span>
                            <span class="flex items-center gap-2 text-slate-600">
                                @if ($item['statusText'] !== '')<span class="badge bg-slate-100 text-slate-800 ring-slate-300">{{ $item['statusText'] }}</span>@endif
                                @if ($item['date'] !== '')<time datetime="{{ $item['date'] }}">{{ Format::date(\Carbon\CarbonImmutable::parse($item['date'])) }}</time>@endif
                            </span>
                        </li>
                    @endforeach
                </ul>
                @if ($result->more)<p class="mt-2 text-sm text-slate-600">{{ __('customers.records.more', ['app' => $result->appName]) }}</p>@endif
            @endif
        </section>
    @endforeach
</div>
