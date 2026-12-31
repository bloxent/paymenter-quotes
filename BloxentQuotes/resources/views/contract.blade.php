@php use Paymenter\Extensions\Others\BloxentQuotes\Contracts; @endphp
<div class="bx bx-page">
    @include('bxquotes::kit')
    <div class="bx-stack">
        <div class="bx-stack is-close"><h1 class="bx-title">{{ __('bxquotes::t.contract') }}</h1><p class="bx-quiet"><a class="bx-link" href="{{ route('services.show', $service) }}" wire:navigate>{{ $service->label }}</a></p></div>
        @if ($contract)
            <section class="bx-box bx-stack">
                <div class="bx-row is-apart"><h2 class="bx-head"><bdi>{{ $contract->name }}</bdi></h2><span class="bx-state {{ $contract->leave_at ? 'is-wait' : 'is-good' }}">{{ $contract->leave_at ? __('bxquotes::t.ends_on', ['day' => $contract->leave_at->isoFormat('LL')]) : __('bxquotes::t.runs') }}</span></div>
                <dl class="bx-facts"><div><dt>{{ __('bxquotes::t.since') }}</dt><dd>{{ $contract->starts_at->isoFormat('LL') }}</dd></div><div><dt>{{ __('bxquotes::t.until') }}</dt><dd>{{ $contract->binds() ? $contract->ends_at->isoFormat('LL') : __('bxquotes::t.open_end') }}</dd></div><div><dt>{{ __('bxquotes::t.price') }}</dt><dd>{{ $service->formattedPrice }}</dd></div></dl>
                <div class="bx-stack is-close" style="max-width: 46rem">@foreach ($contract->said() as $one) <p>{{ $one }}</p> @endforeach @if ($contract->text) <p class="bx-quiet" style="white-space: pre-line">{{ $contract->text }}</p> @endif</div>
            </section>
            @if ($contract->leave_at && $contract->after !== 'end' && $service->expires_at?->isFuture())
                <section class="bx-box bx-stack"><p style="max-width: 46rem">{{ __('bxquotes::t.leaves_about', ['day' => $contract->leave_at->isoFormat('LL')]) }}</p><div class="bx-fit"><x-button.primary type="button" wire:key="do-stay" wire:click="stay" wire:loading.attr="disabled">{{ __('bxquotes::t.stay') }}</x-button.primary></div></section>
            @elseif ($ends)
                <section class="bx-box bx-stack"><h2 class="bx-head">{{ __('bxquotes::t.leave') }}</h2>
                    <p style="max-width: 46rem">{{ __('bxquotes::t.leave_about', ['day' => $ends->isoFormat('LL')]) }}</p>
                    @if ($last && $last->gte(today())) <p class="bx-quiet">{{ __('bxquotes::t.leave_last', ['day' => $last->isoFormat('LL')]) }}</p> @endif
                    <div class="bx-fit"><x-button.danger type="button" wire:key="do-leave" wire:click="leave" wire:confirm="{{ __('bxquotes::t.leave_sure', ['day' => $ends->isoFormat('LL')]) }}" wire:loading.attr="disabled">{{ __('bxquotes::t.leave_do') }}</x-button.danger></div>
                    <p class="bx-quiet" style="max-width: 46rem">{{ __('bxquotes::t.leave_reason') }} <a class="bx-link" href="{{ route('tickets.create') }}" wire:navigate>{{ __('bxquotes::t.write_us') }}</a></p>
                </section>
            @endif
        @endif
        @if ($offers->isNotEmpty())
            <section class="bx-box bx-stack"><div class="bx-stack is-close"><h2 class="bx-head">{{ __('bxquotes::t.longer') }}</h2><p class="bx-quiet">{{ __('bxquotes::t.longer_about') }}</p></div>
                <x-form.checkbox name="sure" wire:model="sure">{{ __('bxquotes::t.agree_bound') }}</x-form.checkbox>
                <ul class="bx-list">
                    @foreach ($offers as $rule)
                        @php $new = Contracts::less($service, $rule); @endphp
                        <li class="bx-row is-apart" wire:key="rule-{{ $rule->id }}" style="align-items: start">
                            <div class="bx-stack is-close" style="flex: 1 1 18rem; max-width: 40rem"><p style="font-weight: 600"><bdi>{{ $rule->name }}</bdi></p>@foreach ($rule->said() as $one) <p class="bx-quiet">{{ $one }}</p> @endforeach @if ($rule->text) <p class="bx-quiet" style="white-space: pre-line">{{ $rule->text }}</p> @endif</div>
                            <div class="bx-stack is-close"><p style="font-weight: 600">@if ($new < (float) $service->price) <s class="bx-quiet" style="font-weight: 400">{{ Contracts::money($service, (float) $service->price) }}</s> @endif {{ Contracts::money($service, $new) }}</p><x-button.primary type="button" wire:click="sign({{ $rule->id }}, '{{ number_format($new, 2, '.', '') }}')" wire:loading.attr="disabled">{{ __('bxquotes::t.sign') }}</x-button.primary></div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</div>
