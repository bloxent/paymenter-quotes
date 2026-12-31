<div class="bx bx-page">
    @include('bxquotes::kit')
    <div class="bx-stack bx-text">
        <div class="bx-stack is-close"><h1 class="bx-title">{{ __('bxquotes::t.give') }}</h1><p class="bx-quiet"><a class="bx-link" href="{{ route('services.show', $service) }}" wire:navigate>{{ $service->label }}</a></p></div>
        <section class="bx-box bx-stack">
            @if ($open)
                <p class="bx-state is-wait">{{ __('bxquotes::t.give_waits') }}</p><p>{{ __('bxquotes::t.give_open', ['email' => $open->email, 'day' => $open->dies_at->isoFormat('LL')]) }}</p>
                <div class="bx-fit"><x-button.secondary type="button" wire:key="do-back" wire:click="back" wire:loading.attr="disabled">{{ __('bxquotes::t.back') }}</x-button.secondary></div>
            @elseif ($no) <p>{{ $no }}</p>
            @else
                <p>{{ __('bxquotes::t.give_about') }}</p>
                <form class="bx-stack" wire:key="form-give" wire:submit="give">
                    <x-form.input type="email" name="email" :label="__('bxquotes::t.email')" required maxlength="255" autocomplete="off" wire:model="email" />
                    <x-form.checkbox name="sure" wire:model="sure">{{ __('bxquotes::t.give_sure') }}</x-form.checkbox>
                    <div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ __('bxquotes::t.give_do') }}</x-button.primary></div>
                </form>
            @endif
        </section>
    </div>
</div>
