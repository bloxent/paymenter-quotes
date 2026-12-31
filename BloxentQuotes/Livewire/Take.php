<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentQuotes\Hands;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Contract;

/** Somebody was given a service, and looks at it first. */
class Take extends Component
{
    #[Locked]
    public string $token = '';

    public bool $sure = false;

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function take()
    {
        $this->validate(['sure' => 'accepted'], attributes: ['sure' => __('bxquotes::t.agree')]);
        $service = Hands::take(Hands::find($this->token) ?? abort(404), Auth::user());
        $this->notify(__('bxquotes::t.taken_done'), 'success', true);

        return $this->redirect(route('services.show', $service), true);
    }

    public function no()
    {
        ($hand = Hands::find($this->token)) && $hand->from_id !== Auth::id() && Hands::end($hand, 'no');

        return $this->redirect(route('dashboard'), true);
    }

    public function render()
    {
        $hand = Hands::find($this->token);

        return view('bxquotes::take', ['hand' => $hand, 'contract' => $hand ? Contract::where('service_id', $hand->service_id)->whereNotNull('starts_at')->first() : null])->layoutData(['title' => __('bxquotes::t.take')]);
    }
}
