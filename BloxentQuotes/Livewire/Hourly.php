<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Livewire;

use App\Classes\Price;
use App\Classes\Settings;
use App\Livewire\Products\Checkout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentQuotes\Hours;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Rate;
use Paymenter\Extensions\Others\BloxentQuotes\Offers;

/** The order form of the shop, with a price for the hour. */
class Hourly extends Checkout
{
    #[Locked]
    public Rate $rate;

    public bool $tos = false;

    public function mount($rate)
    {
        $this->rate = Rate::with(['product.category', 'product.configOptions.children', 'plan.prices'])->where('on', true)->findOrFail($rate instanceof Rate ? $rate->id : $rate);
        abort_unless($this->rate->product && $this->rate->plan, 404);
        $this->product = $this->rate->product;
        $this->category = $this->product->category;
        $this->plan = $this->rate->plan;
        $this->plan_id = $this->plan->id;
        foreach ($this->getCheckoutConfig() as $one) {
            $first = in_array($one['type'], ['select', 'radio'], true) ? array_key_first($one['options']) : null;
            $this->checkoutConfig[$one['name']] ??= $one['default'] ?? $first;
        }
        $this->configOptions = $this->product->configOptions->mapWithKeys(fn ($option): array => [$option->id => match (true) {
            in_array($option->type, ['text', 'number'], true) => null,
            $option->type === 'checkbox' => false,
            default => $option->children->first()?->id,
        }])->all();
    }

    /** The price is counted when the page is drawn. */
    public function updatePricing() {}

    public function rules()
    {
        $rules = parent::rules();
        unset($rules['plan_id']);
        if (config('settings.tos')) {
            $rules['tos'] = ['accepted'];
        }

        return $rules;
    }

    /** @return list<array{option_id: int, value: int}> */
    private function choices(): array
    {
        $all = [];
        foreach ($this->product->configOptions as $option) {
            $value = $this->configOptions[$option->id] ?? null;
            if ($option->type === 'checkbox') {
                in_array($value, [true, 'true', 1, '1'], true) && ($one = $option->children->first()) && $all[] = ['option_id' => $option->id, 'value' => $one->id];
            } elseif (! in_array($option->type, ['text', 'number'], true) && $option->children->contains('id', (int) $value)) {
                $all[] = ['option_id' => $option->id, 'value' => (int) $value];
            }
        }

        return $all;
    }

    /** For a whole month, with tax. */
    public function month(): float
    {
        $price = Offers::normal($this->product, $this->plan, $this->choices(), $this->currency())[0] ?? 0;

        return (float) (new Price(['price' => $price, 'currency' => $this->plan->price($this->currency())->currency], apply_exclusive_tax: true, tax: Settings::tax(Auth::user())))->price;
    }

    public function checkout()
    {
        if (! Auth::check()) {
            return redirect()->guest('login');
        }
        $this->validate(attributes: $this->attributes() + ['tos' => __('product.tos_link')]);
        if (! RateLimiter::attempt('bxquotes-hour:'.Auth::id(), 6, fn (): bool => true, 600)) {
            return $this->notify(__('bxquotes::t.slow'), 'error');
        }
        $texts = $this->product->configOptions->whereIn('type', ['text', 'number'])->map(fn ($one): array => ['key' => $one->env_variable ?: $one->name, 'name' => $one->name, 'value' => (string) $this->configOptions[$one->id]])->values()->all();
        $answers = [];
        foreach ($this->getCheckoutConfig() as $one) {
            $answers[$one['name']] = $this->checkoutConfig[$one['name']] ?? null;
        }
        $meter = Hours::start(Auth::user(), $this->rate, $this->currency(), $answers, array_map(fn (array $one): array => ['option' => $one['option_id'], 'value' => $one['value']], $this->choices()), $texts);

        return $this->redirect(route('services.show', $meter->service_id), true);
    }

    private function currency(): string
    {
        $wants = session('currency', config('settings.default_currency'));
        $has = $this->plan->prices->pluck('currency_code');

        return $has->contains($wants) ? $wants : (string) $has->first();
    }

    public function render()
    {
        $month = $this->month();
        $hour = $this->rate->hour($month);

        return view('bxquotes::hourly', ['month' => $month, 'hour' => $hour, 'code' => $this->currency(), 'no' => Auth::check() ? Hours::refusal(Auth::user(), $this->rate, $hour, $this->currency()) : null])->layoutData(['title' => $this->product->name]);
    }
}
