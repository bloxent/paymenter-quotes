<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Livewire;

use App\Livewire\Component;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentQuotes\Contracts;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Contract;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Rule;

/** The contract of one service: until when, how to get out, and what is offered for staying. */
class Bound extends Component
{
    #[Locked]
    public Service $service;

    public bool $sure = false;

    public function mount(Service $service): void
    {
        abort_unless($service->user_id === Auth::id() && $service->status !== Service::STATUS_CANCELLED, 404);
        $this->service = $service;
    }

    private function contract(): ?Contract
    {
        return Contract::with('service.plan')->where(['service_id' => $this->service->id, 'user_id' => Auth::id()])->whereNotNull('starts_at')->first();
    }

    public function leave(): void
    {
        $contract = Contracts::leave($this->contract() ?? abort(404), Auth::user());
        $this->notify(__('bxquotes::t.leaves_done', ['day' => $contract->leave_at->isoFormat('LL')]), 'success');
    }

    public function stay(): void
    {
        Contracts::stay($this->contract() ?? abort(404));
        $this->notify(__('bxquotes::t.stays_done'), 'success');
    }

    public function sign(int $rule, string $price): void
    {
        $this->validate(['sure' => 'accepted'], attributes: ['sure' => __('bxquotes::t.agree')]);
        abort_unless($this->service->fresh()->user_id === Auth::id(), 403);
        Contracts::sign($this->service, Rule::findOrFail($rule), (float) $price);
        $this->service->refresh();
        $this->sure = false;
        $this->notify(__('bxquotes::t.signed_done'), 'success');
    }

    public function render()
    {
        $contract = $this->contract();
        $offers = Contracts::offered($this->service);
        abort_if(! $contract && $offers->isEmpty(), 404);

        return view('bxquotes::contract', ['contract' => $contract, 'offers' => $offers, 'ends' => $contract && ! $contract->leave_at && $this->service->expires_at && ! $this->service->cancellation()->exists() ? Contracts::earliest($contract, $this->service) : null, 'last' => $contract ? Contracts::until($contract) : null])->layoutData(['title' => __('bxquotes::t.contract'), 'sidebar' => true]);
    }
}
