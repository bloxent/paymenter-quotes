<div class="bx bx-page">
    @include('bxquotes::kit')
    <form class="bx-stack bx-text" wire:submit="send">
        <div class="bx-stack is-close"><h1 class="bx-title">{{ __('bxquotes::t.ask') }}</h1><p class="bx-quiet">{{ __('bxquotes::t.ask_about') }}</p></div>
        <section class="bx-box bx-stack">
            <x-form.textarea name="text" :label="__('bxquotes::t.need')" rows="6" maxlength="4000" required wire:model="text" :placeholder="__('bxquotes::t.need_like')" />
            <x-form.input name="company" :label="__('bxquotes::t.company')" maxlength="160" wire:model="company" />
            @if ($items->isNotEmpty())
                <label class="bx-row" style="gap: .6rem; align-items: start; flex-wrap: nowrap"><input type="checkbox" name="cart" wire:model="cart" style="margin-top: .2rem"><span>{{ __('bxquotes::t.with_cart') }}<br><span class="bx-quiet">{{ $items->map(fn ($one) => $one->quantity.' × '.$one->product->name)->join(', ') }}</span></span></label>
            @endif
            <div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ __('bxquotes::t.send') }}</x-button.primary></div>
        </section>
    </form>
</div>
