@php use Paymenter\Extensions\Others\BloxentQuotes\Hours; @endphp
<section class="bx" style="margin-top: 1rem">
    @include('bxquotes::kit')
    <div class="bx-box bx-stack">
        @if ($rule) <div class="bx-stack is-close"><h2 class="bx-head">{{ __('bxquotes::t.contract') }}</h2>@foreach ($rule->said() as $one) <p>{{ $one }}</p> @endforeach</div> @endif
        @if ($rate) @php $price = $rate->plan->price(); $month = (float) (new \App\Classes\Price(['price' => (float) $price->price, 'currency' => $price->currency], apply_exclusive_tax: true))->price; @endphp
            <div class="bx-row is-apart"><div class="bx-stack is-close"><h2 class="bx-head">{{ __('bxquotes::t.by_hour') }}</h2><p class="bx-quiet">{{ __('bxquotes::t.an_hour', ['sum' => Hours::money($rate->hour($month), $price->currency->code)]) }}</p></div><a class="bx-link" href="{{ route('bxquotes.hourly', $rate) }}" wire:navigate>{{ __('bxquotes::t.choose') }}</a></div> @endif
    </div>
</section>
