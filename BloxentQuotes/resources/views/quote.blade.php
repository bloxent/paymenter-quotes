@php
    use Paymenter\Extensions\Others\BloxentQuotes\Offers;
    $money = fn ($sum) => Offers::money((float) $sum, $quote); $signed = (array) $quote->signed; $exclusive = config('settings.tax_enabled') && $sums['tax'] > 0;
@endphp
<div class="bx bx-page">
    @include('bxquotes::kit')
    <div class="bx-two" style="--bx-side: 23rem">
        <div class="bx-stack">
            <header class="bx-stack is-close"><h1 class="bx-title">{{ $quote->title ?: __('bxquotes::t.quote') }}</h1>
                <p class="bx-quiet"><bdi dir="ltr">{{ $quote->number }}</bdi>, {{ $quote->sent_at?->isoFormat('LL') }}. {{ __('bxquotes::t.for') }} {{ $quote->company ?: $quote->who() }}</p></header>
            @if ($quote->text) <p style="white-space: pre-line; max-width: 46rem">{{ $quote->text }}</p> @endif
            <section class="bx-box">
                <ul class="bx-list">
                    @foreach ($quote->lines as $line)
                        @php $price = Offers::price($line, $quote, $buyer); $on = ! $line->optional || ($open ? in_array($line->id, $chosen, true) : $line->taken); $normal = $line->normal !== null && $line->normal - $line->price >= 0.005; @endphp
                        <li class="bx-stack is-close" wire:key="line-{{ $line->id }}" @style(['opacity: .6' => ! $on])>
                            <div class="bx-row is-apart" style="align-items: start; flex-wrap: nowrap">
                                <div class="bx-stack is-close">
                                    @if ($line->optional && $open) <label class="bx-row" style="gap: .6rem; font-weight: 600; flex-wrap: nowrap"><input type="checkbox" name="with-{{ $line->id }}" wire:model.live="with.{{ $line->id }}"><span>{{ $line->name }}</span></label>
                                    @else <p style="font-weight: 600">{{ $line->quantity > 1 ? $line->quantity.' × ' : '' }}{{ $line->name }}</p> @endif
                                    @if ($line->optional) <p class="bx-quiet">{{ __($on || $open ? 'bxquotes::t.optional' : 'bxquotes::t.not_taken') }}{{ $line->quantity > 1 && $open ? ', '.$line->quantity.' ×' : '' }}</p> @endif
                                    @if ($line->text) <p style="white-space: pre-line">{{ $line->text }}</p> @endif
                                    @php $has = collect($line->options)->filter(fn ($one) => filled($one['value'] ?? null) && ($one['value_name'] ?? 'No') !== 'No'); @endphp
                                    @if ($has->isNotEmpty()) <p class="bx-quiet">{{ $has->map(fn ($one) => $one['option_name'].($one['value_name'] === 'Yes' ? '' : ': '.$one['value_name']))->join(', ') }}</p> @endif
                                </div>
                                <div class="bx-stack is-close" style="text-align: end; flex: none">
                                    <p style="font-weight: 600">@if ($normal) <s class="bx-quiet" style="font-weight: 400">{{ $money((new \App\Classes\Price(['price' => $line->normal, 'currency' => $quote->currency], apply_exclusive_tax: true, tax: \App\Classes\Settings::tax($buyer)))->price * $line->quantity) }}</s> @endif {{ $money($price->price * $line->quantity) }}</p>
                                    <p class="bx-quiet">{{ $line->repeats() ? Offers::every($line->plan) : __('bxquotes::t.once') }}</p>
                                    @if ($price->setup_fee > 0) <p class="bx-quiet">{{ __('bxquotes::t.setup', ['sum' => $money($price->setup_fee * $line->quantity)]) }}</p> @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
            @if ($terms->isNotEmpty())
                <section class="bx-box bx-stack"><h2 class="bx-head">{{ __('bxquotes::t.contract') }}</h2>
                    @foreach ($terms->unique('id') as $rule) <div class="bx-stack is-close" style="max-width: 46rem">@if ($terms->unique('id')->count() > 1) <p style="font-weight: 600">{{ $quote->lines->filter(fn ($one) => $terms->get($one->product_id)?->id === $rule->id)->pluck('name')->join(', ') }}</p> @endif @foreach ($rule->said(false) as $one) <p>{{ $one }}</p> @endforeach @if ($rule->text) <p class="bx-quiet" style="white-space: pre-line">{{ $rule->text }}</p> @endif</div> @endforeach
                </section>
            @endif
            @if ($quote->foot) <section class="bx-box"><p style="white-space: pre-line; max-width: 46rem">{{ $quote->foot }}</p></section> @endif
            @if ($mine && ($quote->words->isNotEmpty() || in_array($quote->state, ['sent', 'declined', 'old'])))
                <section class="bx-box bx-stack"><h2 class="bx-head">{{ __('bxquotes::t.questions') }}</h2>
                    @foreach ($quote->words as $one)
                        <div class="{{ $one->team ? 'bx-in ' : '' }}bx-stack is-close" wire:key="word-{{ $one->id }}"><p class="bx-quiet">{{ $one->team ? config('app.name') : __('bxquotes::t.you') }}, {{ $one->created_at->diffForHumans() }}</p><p style="white-space: pre-line; overflow-wrap: anywhere">{{ $one->text }}</p></div>
                    @endforeach
                    @if ($quote->state !== 'accepted')
                        <form class="bx-stack" wire:key="form-write" wire:submit="write"><x-form.textarea name="text" :label="__('bxquotes::t.question')" rows="3" maxlength="4000" wire:model="text" /><div class="bx-fit"><x-button.secondary type="submit" wire:loading.attr="disabled">{{ __('bxquotes::t.send') }}</x-button.secondary></div></form>
                    @endif
                </section>
            @endif
        </div>
        <section class="bx-box bx-stack is-last" x-data="{ no: false }">
            <div class="bx-row is-apart"><h2 class="bx-head">{{ __('bxquotes::t.sum') }}</h2>
                <span class="bx-state {{ ['accepted' => 'is-good', 'sent' => $open ? 'is-wait' : ''][$quote->state] ?? '' }}">{{ __('bxquotes::t.is_'.($quote->state === 'sent' && ! $open ? 'old' : $quote->state)) }}</span></div>
            <dl class="bx-stack is-close">
                <div class="bx-row is-apart"><dt>{{ __('bxquotes::t.first_bill') }}</dt><dd style="font-weight: 700; font-size: 1.35rem">{{ $money($sums['now']) }}</dd></div>
                @if ($exclusive) <div class="bx-row is-apart bx-quiet"><dt>{{ __('bxquotes::t.tax_in') }}</dt><dd>{{ $money($sums['tax']) }}</dd></div> @endif
                @foreach ($sums['later'] as $every => $sum) <div class="bx-row is-apart"><dt>{{ __('bxquotes::t.later') }}</dt><dd>{{ $money($sum) }} {{ $every }}</dd></div> @endforeach
            </dl>
            @if ($open)
                <p class="bx-quiet">{{ __('bxquotes::t.good_until', ['day' => $quote->until->isoFormat('LL')]) }}. {{ trans_choice('bxquotes::t.pay_within', $quote->pay_days, ['count' => $quote->pay_days]) }}</p>
                @guest <x-button.primary type="button" wire:key="do-accept" wire:click="accept">{{ __('bxquotes::t.sign_in') }}</x-button.primary><p class="bx-quiet">{{ __('bxquotes::t.sign_in_about') }}</p>
                @elseif ($mine)
                    <form class="bx-stack" wire:key="form-accept" wire:submit="accept">
                        @foreach ($asks as $id => $all)
                            @continue($quote->lines->firstWhere('id', $id)->optional && ! in_array($id, $chosen, true))
                            <div class="bx-stack" wire:key="asks-{{ $id }}"><p style="font-weight: 600">{{ $quote->lines->firstWhere('id', $id)->name }}</p>
                            @foreach ($all as $one)
                                @php $one = (object) $one; @endphp
                                <x-form.configoption :config="$one" :name="'answers.'.$id.'.'.$one->name">
                                    @foreach ($one->type === 'select' ? $one->options : [] as $value => $name) <option value="{{ $value }}">{{ $name }}</option> @endforeach
                                    @foreach ($one->type === 'radio' ? $one->options : [] as $value => $name) <label class="bx-row" style="gap: .5rem"><input type="radio" name="answer-{{ $id }}-{{ $one->name }}" wire:model="answers.{{ $id }}.{{ $one->name }}" value="{{ $value }}"> {{ $name }}</label> @endforeach
                                </x-form.configoption>
                            @endforeach</div>
                        @endforeach
                        <x-form.input name="name" :label="__('bxquotes::t.your_name')" required maxlength="120" autocomplete="name" wire:model="name" />
                        <x-form.checkbox name="sure" wire:model="sure">{{ __($terms->isNotEmpty() ? 'bxquotes::t.agree_bound' : 'bxquotes::t.agree_quote') }}@if (config('settings.tos')) {{ __('bxquotes::t.and') }} <a class="bx-link" href="{{ config('settings.tos') }}" target="_blank" rel="noopener">{{ __('product.tos_link') }}</a>@endif</x-form.checkbox>
                        <x-button.primary type="submit" wire:loading.attr="disabled">{{ __('bxquotes::t.accept') }}</x-button.primary>
                    </form>
                    <button type="button" class="bx-link" x-show="! no" x-on:click="no = true">{{ __('bxquotes::t.decline') }}</button>
                    <form class="bx-stack" x-show="no" x-cloak wire:key="form-decline" wire:submit="decline"><x-form.textarea name="why" :label="__('bxquotes::t.why')" rows="3" maxlength="1000" wire:model="why" /><div class="bx-row"><x-button.secondary type="submit" class="!w-fit">{{ __('bxquotes::t.decline_do') }}</x-button.secondary><button type="button" class="bx-link" x-on:click="no = false">{{ __('bxquotes::t.not_now') }}</button></div></form>
                @else <p>{{ __('bxquotes::t.not_yours') }}</p> @endguest
            @elseif ($quote->state === 'accepted')
                <p>{{ __('bxquotes::t.accepted_by', ['name' => $signed['name'] ?? '', 'day' => $quote->decided_at?->isoFormat('LL')]) }}</p>
                @if ($mine && $quote->invoice_id) <a href="{{ route('invoices.show', $quote->invoice_id) }}" wire:navigate><x-button.primary type="button" tabindex="-1">{{ __('bxquotes::t.to_bill') }}</x-button.primary></a> @endif
            @elseif ($quote->state !== 'declined') <p>{{ __('bxquotes::t.too_late') }}</p> @endif
            <a class="bx-link" href="{{ route('bxquotes.pdf', $quote->token) }}">{{ __('bxquotes::t.pdf') }}</a>
        </section>
    </div>
</div>
