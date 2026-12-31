@php $tone = ['asked' => 'is-wait', 'sent' => 'is-wait', 'accepted' => 'is-good', 'declined' => '', 'old' => '']; @endphp
<div class="bx bx-page">
    @include('bxquotes::kit')
    <div class="bx-stack">
        <div class="bx-stack is-close"><h1 class="bx-title">{{ __('bxquotes::t.menu') }}</h1><p class="bx-quiet">{{ __('bxquotes::t.about') }}</p></div>
        <section class="bx-box bx-stack">
            <div class="bx-row is-apart"><h2 class="bx-head">{{ __('bxquotes::t.quotes') }}</h2>@if ($ask) <a href="{{ route('bxquotes.ask') }}" wire:navigate><x-button.primary type="button" tabindex="-1">{{ __('bxquotes::t.ask') }}</x-button.primary></a> @endif</div>
            @if ($quotes->isEmpty()) <p class="bx-quiet">{{ __('bxquotes::t.none') }}</p> @endif
            <ul class="bx-list">
                @foreach ($quotes as $one)
                    <li class="bx-row is-apart" wire:key="quote-{{ $one->id }}">
                        <div class="bx-stack is-close"><p style="font-weight: 600">@if ($one->state === 'asked') {{ __('bxquotes::t.asked_on', ['day' => $one->created_at->isoFormat('LL')]) }} @else <a class="bx-link" href="{{ route('bxquotes.quote', $one->token) }}" wire:navigate>{{ $one->title ?: __('bxquotes::t.quote') }}</a> @endif</p>
                            @if ($one->number) <p class="bx-quiet"><bdi dir="ltr">{{ $one->number }}</bdi>@if ($one->isOpen()), {{ __('bxquotes::t.good_until', ['day' => $one->until->isoFormat('LL')]) }}@endif</p> @endif</div>
                        <span class="bx-state {{ $tone[$one->state] }}">{{ __("bxquotes::t.is_$one->state") }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
        @if ($contracts->isNotEmpty())
            <section class="bx-box bx-stack"><h2 class="bx-head">{{ __('bxquotes::t.contracts') }}</h2>
                <ul class="bx-list">
                    @foreach ($contracts as $one)
                        <li class="bx-row is-apart" wire:key="contract-{{ $one->id }}">
                            <div class="bx-stack is-close"><p style="font-weight: 600">{{ $one->service->label }}</p><p class="bx-quiet">{{ $one->leave_at ? __('bxquotes::t.ends_on', ['day' => $one->leave_at->isoFormat('LL')]) : ($one->binds() ? __('bxquotes::t.bound_until', ['day' => $one->ends_at->isoFormat('LL')]) : __('bxquotes::t.goes_on')) }}</p></div>
                            <a class="bx-link" href="{{ route('bxquotes.contract', $one->service_id) }}" wire:navigate>{{ __('bxquotes::t.open') }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</div>
