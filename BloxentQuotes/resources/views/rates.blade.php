@php use Paymenter\Extensions\Others\BloxentQuotes\Hours; @endphp
<div class="bx bx-page">
    @include('bxquotes::kit')
    <header class="bx-text bx-stack is-close"><h1 class="bx-title">{{ __('bxquotes::t.by_hour') }}</h1><p class="bx-quiet">{{ __('bxquotes::t.hour_about') }}</p></header>
    @if ($rates->isEmpty()) <section class="bx-box"><p class="bx-quiet">{{ __('bxquotes::t.no_rates') }}</p></section> @endif
    <ul class="bx-grid">
        @foreach ($rates as $one)
            @php $price = $one->plan->price(); $month = (float) (new \App\Classes\Price(['price' => (float) $price->price, 'currency' => $price->currency], apply_exclusive_tax: true))->price; @endphp
            <li class="bx-box bx-stack" wire:key="rate-{{ $one->id }}">
                <div class="bx-stack is-close" style="flex: 1"><h2 class="bx-head">{{ $one->product->name }}</h2>
                    <p style="font-weight: 700; font-size: 1.35rem">{{ __('bxquotes::t.an_hour', ['sum' => Hours::money($one->hour($month), $price->currency->code)]) }}</p>
                    @if ($one->cap) <p class="bx-quiet">{{ __('bxquotes::t.at_most', ['sum' => Hours::money($month, $price->currency->code)]) }}</p> @endif</div>
                <a href="{{ route('bxquotes.hourly', $one) }}" wire:navigate><x-button.primary type="button" tabindex="-1">{{ __('bxquotes::t.choose') }}</x-button.primary></a>
            </li>
        @endforeach
    </ul>
</div>
