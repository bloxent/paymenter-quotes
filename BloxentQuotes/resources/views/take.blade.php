<div class="bx bx-page">
    @include('bxquotes::kit')
    <div class="bx-stack bx-text">
        <h1 class="bx-title">{{ __('bxquotes::t.take') }}</h1>
        <section class="bx-box bx-stack">
            @if (! $hand) <p>{{ __('bxquotes::t.take_gone') }}</p>
            @elseif ($hand->from_id === auth()->id()) <p>{{ __('bxquotes::t.take_own') }}</p>
            @else
                <p>{{ __('bxquotes::t.take_about', ['name' => $hand->from?->name]) }}</p>
                <dl class="bx-facts"><div><dt>{{ __('bxquotes::t.what') }}</dt><dd>{{ $hand->service->product->name }}</dd></div><div><dt>{{ __('bxquotes::t.price') }}</dt><dd>{{ $hand->service->formattedPrice }}@if ($hand->service->plan?->type === 'recurring') {{ \Paymenter\Extensions\Others\BloxentQuotes\Offers::every($hand->service->plan) }}@endif</dd></div>@if ($hand->service->expires_at) <div><dt>{{ __('bxquotes::t.next_bill') }}</dt><dd>{{ $hand->service->expires_at->isoFormat('LL') }}</dd></div> @endif</dl>
                @if ($contract) <div class="bx-stack is-close"><p style="font-weight: 600">{{ $contract->leave_at ? __('bxquotes::t.ends_on', ['day' => $contract->leave_at->isoFormat('LL')]) : ($contract->binds() ? __('bxquotes::t.bound_until', ['day' => $contract->ends_at->isoFormat('LL')]) : __('bxquotes::t.goes_on')) }}</p>@foreach ($contract->said() as $one) <p class="bx-quiet">{{ $one }}</p> @endforeach @if ($contract->text) <p class="bx-quiet" style="white-space: pre-line">{{ $contract->text }}</p> @endif</div> @endif
                <form class="bx-stack" wire:key="form-take" wire:submit="take">
                    <x-form.checkbox name="sure" wire:model="sure">{{ __($contract ? 'bxquotes::t.take_sure_bound' : 'bxquotes::t.take_sure') }}</x-form.checkbox>
                    <div class="bx-row"><x-button.primary type="submit" class="!w-fit" wire:loading.attr="disabled">{{ __('bxquotes::t.take_do') }}</x-button.primary><button type="button" class="bx-link" wire:key="do-no" wire:click="no" wire:confirm="{{ __('bxquotes::t.take_no_sure') }}">{{ __('bxquotes::t.take_no') }}</button></div>
                </form>
            @endif
        </section>
    </div>
</div>
