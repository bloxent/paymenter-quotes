@php use Paymenter\Extensions\Others\BloxentQuotes\Hours; $tone = ['runs' => 'is-good', 'rests' => '', 'held' => 'is-bad', 'empty' => 'is-bad', 'done' => '']; $this_month = $meter->usage->firstWhere('month', now()->format('Y-m')); @endphp
<div class="bx bx-page" wire:poll.60s>
    @include('bxquotes::kit')
    <div class="bx-stack">
        <div class="bx-stack is-close"><h1 class="bx-title">{{ __('bxquotes::t.by_hour') }}</h1><p class="bx-quiet"><a class="bx-link" href="{{ route('services.show', $service) }}" wire:navigate>{{ $service->label }}</a></p></div>
        <section class="bx-box bx-stack">
            <div class="bx-row is-apart"><h2 class="bx-head">{{ __('bxquotes::t.an_hour', ['sum' => Hours::money($meter->state === 'done' ? $meter->hour : $meter->now(), $code)]) }}</h2><span class="bx-state {{ $tone[$meter->state] }}">{{ __("bxquotes::t.meter_$meter->state") }}</span></div>
            <dl class="bx-facts"><div><dt>{{ __('bxquotes::t.this_month') }}</dt><dd>{{ Hours::money((float) ($this_month->sum ?? 0), $code) }}</dd></div><div><dt>{{ __('bxquotes::t.credit_left') }}</dt><dd>{{ Hours::money($left, $code) }}</dd></div>@if ($long) <div><dt>{{ __('bxquotes::t.lasts') }}</dt><dd>{{ $long }}</dd></div> @endif @if ($meter->cap) <div><dt>{{ __('bxquotes::t.most_month') }}</dt><dd>{{ Hours::money($meter->month, $code) }}</dd></div> @endif</dl>
            @if ($meter->state === 'empty') <p style="max-width: 46rem">{{ __('bxquotes::t.empty_about', ['day' => Hours::dies($meter)->isoFormat('LL')]) }}</p> @endif
            @if ($meter->state === 'held') <p>{{ __('bxquotes::t.held_about') }}</p> @endif
            @if ($meter->state !== 'done')
                <div class="bx-row">
                    @if ($meter->state === 'runs') <x-button.secondary type="button" class="!w-fit" wire:key="rest" wire:click="rest" wire:confirm="{{ __('bxquotes::t.rest_sure') }}" wire:loading.attr="disabled">{{ __('bxquotes::t.rest') }}</x-button.secondary>
                    @elseif ($meter->state === 'rests') <x-button.primary type="button" class="!w-fit" wire:key="wake" wire:click="wake" wire:loading.attr="disabled">{{ __('bxquotes::t.wake') }}</x-button.primary> @endif
                    <a class="bx-link" href="{{ route('account.credits') }}" wire:navigate>{{ __('bxquotes::t.add_credit') }}</a>
                </div>
            @endif
        </section>
        @if (! in_array($meter->state, ['done', 'held']))
            <section class="bx-box bx-stack"><h2 class="bx-head">{{ __('bxquotes::t.to_month') }}</h2><p style="max-width: 46rem">{{ __('bxquotes::t.to_month_about', ['sum' => (string) $service->formattedPrice]) }}</p><div class="bx-fit"><x-button.secondary type="button" wire:key="monthly" wire:click="monthly" wire:loading.attr="disabled">{{ __('bxquotes::t.to_month_do') }}</x-button.secondary></div></section>
        @endif
        @if ($meter->usage->isNotEmpty())
            <section class="bx-box bx-stack"><h2 class="bx-head">{{ __('bxquotes::t.months') }}</h2><div class="bx-wide"><table><thead><tr><th>{{ __('bxquotes::t.month') }}</th><th>{{ __('bxquotes::t.time_on') }}</th><th>{{ __('bxquotes::t.time_off') }}</th><th>{{ __('bxquotes::t.sum') }}</th><th></th></tr></thead><tbody>
                @foreach ($meter->usage->reverse() as $one) <tr><td>{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $one->month)->isoFormat('MMMM YYYY') }}</td><td>{{ number_format($one->on / 3600, 1) }} h</td><td>{{ number_format($one->off / 3600, 1) }} h</td><td>{{ Hours::money($one->sum, $code) }}</td><td>@if ($one->invoice_id) <a class="bx-link" href="{{ route('invoices.show', $one->invoice_id) }}" wire:navigate>{{ __('bxquotes::t.bill') }}</a> @endif</td></tr> @endforeach
            </tbody></table></div><p class="bx-quiet">{{ __('bxquotes::t.months_about') }}</p></section>
        @endif
    </div>
</div>
