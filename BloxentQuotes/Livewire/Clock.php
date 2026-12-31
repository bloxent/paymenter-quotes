<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Livewire;

use App\Livewire\Component;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentQuotes\Hours;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Meter;

/** What a service by the hour has cost, and its switch. */
class Clock extends Component
{
    #[Locked]
    public Service $service;

    public function mount(Service $service): void
    {
        abort_unless($service->user_id === Auth::id(), 404);
        $this->service = $service;
        $this->meter();
    }

    private function meter(): Meter
    {
        return Meter::with('service.plan', 'user', 'usage')->where(['service_id' => $this->service->id, 'user_id' => Auth::id()])->firstOrFail();
    }

    public function rest(): void
    {
        Hours::rest($this->meter());
        $this->notify(__('bxquotes::t.rests_done'), 'success');
    }

    public function wake(): void
    {
        Hours::wake($this->meter());
        $this->notify(__('bxquotes::t.wakes_done'), 'success');
    }

    public function monthly()
    {
        return $this->redirect(route('invoices.show', Hours::monthly($this->meter())), true);
    }

    public function render()
    {
        $meter = $this->meter();
        $code = $this->service->currency_code;
        $left = max(0, Hours::credit($meter->user, $code) - Hours::owed($meter->user, $code));
        $speed = Hours::speed($meter->user, $code);

        return view('bxquotes::clock', ['meter' => $meter, 'code' => $code, 'left' => $left, 'long' => $speed > 0 ? Hours::long((int) floor($left / $speed)) : null])->layoutData(['title' => __('bxquotes::t.by_hour'), 'sidebar' => true]);
    }
}
