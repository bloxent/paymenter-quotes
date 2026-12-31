<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Contract;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Quote;
use Paymenter\Extensions\Others\BloxentQuotes\Offers;

/** Quotes and contracts of a customer. */
class Mine extends Component
{
    public function render()
    {
        return view('bxquotes::mine', [
            'quotes' => Quote::with('lines.plan', 'currency')->where('user_id', Auth::id())->whereIn('state', ['asked', 'sent', 'accepted', 'declined', 'old'])->latest('id')->limit(50)->get(),
            'contracts' => Contract::with('service.product')->where('user_id', Auth::id())->whereNotNull('starts_at')->whereHas('service', fn ($all) => $all->whereIn('status', ['active', 'suspended']))->orderBy('ends_at')->get(),
            'ask' => Offers::$set['ask'],
        ])->layoutData(['title' => __('bxquotes::t.menu'), 'sidebar' => true]);
    }
}
