<section class="bx" style="margin-top: 1rem">
    @include('bxquotes::kit')
    <div class="bx-box bx-stack">
        @foreach ($rules as $product => $rule)
            <div class="bx-stack is-close"><h2 class="bx-head">{{ __('bxquotes::t.contract') }}: {{ $names[$product] ?? '' }}</h2>@foreach ($rule->said() as $one) <p>{{ $one }}</p> @endforeach @if ($rule->text) <p class="bx-quiet" style="white-space: pre-line">{{ $rule->text }}</p> @endif</div>
        @endforeach
        @if ($rules) <p class="bx-quiet">{{ __('bxquotes::t.cart_bound') }}</p> @endif
        @if ($ask) <div class="bx-row is-apart"><p>{{ __('bxquotes::t.cart_ask') }}</p><a class="bx-link" href="{{ route('bxquotes.ask') }}">{{ __('bxquotes::t.ask') }}</a></div> @endif
    </div>
</section>
