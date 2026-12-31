@php use Paymenter\Extensions\Others\BloxentQuotes\Hours; @endphp
<div class="bx bx-page">
    @include('bxquotes::kit')
    <form class="bx-two" style="--bx-side: 24rem" wire:submit="checkout">
        <div class="bx-stack">
            <h1 class="bx-title">{{ $product->name }}</h1>
            @php $config = $this->getCheckoutConfig(); @endphp
            @if ($product->configOptions->isNotEmpty() || $config)
                <section class="bx-box bx-stack">
                    @foreach ($product->configOptions as $one)
                        <x-form.configoption :config="$one" :name="'configOptions.'.$one->id" :showPriceTag="false" :plan="$plan">
                            @foreach ($one->type === 'select' ? $one->children : [] as $value) <option value="{{ $value->id }}">{{ $value->name }}</option> @endforeach
                            @foreach ($one->type === 'radio' ? $one->children : [] as $value) <label class="bx-row" style="gap: .5rem"><input type="radio" name="option-{{ $one->id }}" wire:model.live="configOptions.{{ $one->id }}" value="{{ $value->id }}"> {{ $value->name }}</label> @endforeach
                        </x-form.configoption>
                    @endforeach
                    @foreach ($config as $one)
                        @php $one = (object) $one; @endphp
                        <x-form.configoption :config="$one" :name="'checkoutConfig.'.$one->name">
                            @foreach ($one->type === 'select' ? $one->options : [] as $value => $name) <option value="{{ $value }}">{{ $name }}</option> @endforeach
                            @foreach ($one->type === 'radio' ? $one->options : [] as $value => $name) <label class="bx-row" style="gap: .5rem"><input type="radio" name="answer-{{ $one->name }}" wire:model.live="checkoutConfig.{{ $one->name }}" value="{{ $value }}"> {{ $name }}</label> @endforeach
                        </x-form.configoption>
                    @endforeach
                </section>
            @endif
            @if ($product->description) <section class="bx-box bx-prose">{!! $product->description !!}</section> @endif
        </div>
        <section class="bx-box bx-stack is-last">
            <p style="font-weight: 700; font-size: 1.5rem">{{ __('bxquotes::t.an_hour', ['sum' => Hours::money($hour, $code)]) }}</p>
            <ul class="bx-stack is-close">
                @if ($rate->cap) <li>{{ __('bxquotes::t.at_most', ['sum' => Hours::money($month, $code)]) }}</li> @endif
                <li>{{ __('bxquotes::t.from_credit') }}</li>
                <li>{{ $rate->idle ? __('bxquotes::t.off_costs', ['sum' => Hours::money($hour * $rate->idle / 100, $code)]) : __('bxquotes::t.off_nothing') }}</li>
                <li>{{ trans_choice('bxquotes::t.dry', $rate->keep, ['count' => $rate->keep]) }}</li>
            </ul>
            @if ($no)
                <p class="bx-state is-wait" role="alert">{{ $no->getMessage() }}</p>
                @if (in_array($no->why, ['too_little', 'empty_first'])) <a href="{{ route('account.credits') }}" wire:navigate><x-button.primary type="button" tabindex="-1">{{ __('bxquotes::t.add_credit') }}</x-button.primary></a>
                @elseif ($no->why === 'verify') <a class="bx-link" href="{{ route('verification.notice') }}" wire:navigate>{{ __('bxquotes::t.verify_now') }}</a> @endif
            @else
                @if (config('settings.tos')) <x-form.checkbox wire:model="tos" name="tos">{{ __('product.tos') }} <a class="bx-link" href="{{ config('settings.tos') }}" target="_blank" rel="noopener">{{ __('product.tos_link') }}</a></x-form.checkbox> @endif
                <x-button.primary type="submit" wire:loading.attr="disabled">{{ __('bxquotes::t.begin') }}</x-button.primary>
            @endif
        </section>
    </form>
</div>
