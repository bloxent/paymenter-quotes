<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Livewire;

use App\Livewire\Component;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentQuotes\Hands;

/** The owner gives a service away. */
class Give extends Component
{
    #[Locked]
    public Service $service;

    public string $email = '';

    public bool $sure = false;

    public function mount(Service $service): void
    {
        abort_unless(Hands::$on && $service->user_id === Auth::id(), 404);
        $this->service = $service;
    }

    public function give(): void
    {
        $this->validate(['email' => 'required|email|max:255', 'sure' => 'accepted'], attributes: ['email' => __('bxquotes::t.email'), 'sure' => __('bxquotes::t.agree')]);
        Hands::give($this->service, Auth::user(), $this->email);
        $this->reset('email', 'sure');
        $this->notify(__('bxquotes::t.given_done'), 'success');
    }

    public function back(): void
    {
        ($open = Hands::open($this->service)) && $open->from_id === Auth::id() && Hands::end($open, 'back');
        $this->notify(__('bxquotes::t.back_done'), 'success');
    }

    public function render()
    {
        $why = Hands::stops($this->service->fresh());

        return view('bxquotes::give', ['open' => Hands::open($this->service), 'no' => $why ? Hands::no($why)->getMessage() : null])->layoutData(['title' => __('bxquotes::t.give'), 'sidebar' => true]);
    }
}
