<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Livewire;

use App\Classes\Cart;
use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Paymenter\Extensions\Others\BloxentQuotes\Offers;

/** Somebody wants a price in writing. */
class Ask extends Component
{
    public string $text = '';

    public string $company = '';

    public bool $cart = true;

    public function mount(): void
    {
        abort_unless(Offers::$set['ask'], 404);
    }

    public function send()
    {
        $this->validate(['text' => 'required|string|min:10|max:4000', 'company' => 'nullable|string|max:160'], attributes: ['text' => __('bxquotes::t.need'), 'company' => __('bxquotes::t.company')]);
        if (! RateLimiter::attempt('bxquotes-ask:'.Auth::id(), 5, fn (): bool => true, 3600)) {
            return $this->notify(__('bxquotes::t.slow'), 'error');
        }
        $with = $this->cart ? Cart::items() : collect();
        Offers::ask(Auth::user(), $this->text, $this->company, $with, $with->isNotEmpty() ? Cart::get()->currency_code : session('currency'));
        $this->notify(__('bxquotes::t.asked_done'), 'success', true);

        return $this->redirect(route('bxquotes.mine'), true);
    }

    public function render()
    {
        return view('bxquotes::new', ['items' => Cart::items()])->layoutData(['title' => __('bxquotes::t.ask'), 'sidebar' => true]);
    }
}
