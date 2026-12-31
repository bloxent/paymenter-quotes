<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Livewire;

use App\Livewire\Component;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Rate;

/** Everything that can be paid by the hour. */
class Rates extends Component
{
    public function render()
    {
        return view('bxquotes::rates', ['rates' => Rate::with('product.category', 'plan.prices')->where('on', true)->orderBy('id')->get()->filter(fn (Rate $one): bool => $one->product && ! $one->product->hidden && $one->plan?->price()->available)])->layoutData(['title' => __('bxquotes::t.by_hour')]);
    }
}
