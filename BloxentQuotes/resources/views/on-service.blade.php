{{-- Put at the end of the page of a service, in every theme. --}}
@php use Paymenter\Extensions\Others\BloxentQuotes\Hours; @endphp
<section class="bx" style="margin-top: 1rem">
    @include('bxquotes::kit')
    <div class="bx-box"><ul class="bx-list">
        @if ($contract || $offers->isNotEmpty())
            <li class="bx-row is-apart"><div class="bx-stack is-close"><h2 class="bx-head">{{ __($contract ? 'bxquotes::t.contract' : 'bxquotes::t.longer') }}</h2><p class="bx-quiet">{{ ! $contract ? $offers->pluck('name')->join(', ') : ($contract->leave_at ? __('bxquotes::t.ends_on', ['day' => $contract->leave_at->isoFormat('LL')]) : ($contract->binds() ? __('bxquotes::t.bound_until', ['day' => $contract->ends_at->isoFormat('LL')]) : __('bxquotes::t.goes_on'))) }}</p></div><a class="bx-link" href="{{ route('bxquotes.contract', $service) }}" wire:navigate>{{ __('bxquotes::t.open') }}</a></li>
        @endif
        @if ($meter)
            <li class="bx-row is-apart"><div class="bx-stack is-close"><h2 class="bx-head">{{ __('bxquotes::t.by_hour') }}</h2><p class="bx-quiet">{{ __("bxquotes::t.meter_$meter->state") }}, {{ __('bxquotes::t.an_hour', ['sum' => Hours::money($meter->now(), $service->currency_code)]) }}</p></div><a class="bx-link" href="{{ route('bxquotes.clock', $service) }}" wire:navigate>{{ __('bxquotes::t.open') }}</a></li>
        @endif
        @if ($give)
            <li class="bx-row is-apart"><div class="bx-stack is-close"><h2 class="bx-head">{{ __('bxquotes::t.give') }}</h2><p class="bx-quiet">{{ __('bxquotes::t.give_short') }}</p></div><a class="bx-link" href="{{ route('bxquotes.give', $service) }}" wire:navigate>{{ __('bxquotes::t.open') }}</a></li>
        @endif
    </ul></div>
</section>
