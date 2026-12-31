<?php

namespace Paymenter\Extensions\Others\BloxentQuotes;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Events\Service\Created as ServiceCreated;
use App\Events\Service\Updated as ServiceUpdated;
use App\Helpers\ExtensionHelper;
use App\Livewire\Cart;
use App\Livewire\Products\Checkout;
use App\Livewire\Services\Cancel;
use App\Livewire\Services\Show;
use App\Models\Service;
use App\Models\ServiceCancellation;
use App\Models\ServiceUpgrade;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentQuotes\Livewire\Ask;
use Paymenter\Extensions\Others\BloxentQuotes\Livewire\Bound;
use Paymenter\Extensions\Others\BloxentQuotes\Livewire\Clock;
use Paymenter\Extensions\Others\BloxentQuotes\Livewire\Give;
use Paymenter\Extensions\Others\BloxentQuotes\Livewire\Hourly;
use Paymenter\Extensions\Others\BloxentQuotes\Livewire\Mine;
use Paymenter\Extensions\Others\BloxentQuotes\Livewire\One;
use Paymenter\Extensions\Others\BloxentQuotes\Livewire\Rates;
use Paymenter\Extensions\Others\BloxentQuotes\Livewire\Take;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Contract;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Hand;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Meter;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Quote;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Rate;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Word;

use function Livewire\on;

#[ExtensionMeta(
    name: 'Quotes',
    description: 'Quotes that become an order with one yes, contracts with a term, servers paid by the hour, and services that go to another person.',
    version: '1.0.0',
    author: 'Bloxent by zrzur.com',
    url: 'https://github.com/bloxent/paymenter-quotes',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cGF0aCBkPSJNMjQgMjJhMTAgMTAgMCAwIDEgMTAtMTBoNDJsMjggMjh2NjZhMTAgMTAgMCAwIDEtMTAgMTBIMzRhMTAgMTAgMCAwIDEtMTAtMTBaIiBmaWxsPSIjNTc1MTk5Ii8+PHBhdGggZD0iTTc2IDEybDI4IDI4SDg0YTggOCAwIDAgMS04LThaIiBmaWxsPSIjOEY4N0UwIi8+PHJlY3QgeD0iMzgiIHk9IjM4IiB3aWR0aD0iMjYiIGhlaWdodD0iOCIgcng9IjQiIGZpbGw9IiNFREVCRkEiLz48cmVjdCB4PSIzOCIgeT0iNTYiIHdpZHRoPSI1MiIgaGVpZ2h0PSI4IiByeD0iNCIgZmlsbD0iIzhGODdFMCIvPjxyZWN0IHg9IjM4IiB5PSI3MiIgd2lkdGg9IjM4IiBoZWlnaHQ9IjgiIHJ4PSI0IiBmaWxsPSIjOEY4N0UwIi8+PHBhdGggZD0iTTM2IDEwMmM4LTE0IDE0LTE0IDE0LTVzNyA3IDEyIDAgOC01IDEwIDAgOSA0IDIwLTEiIHN0cm9rZT0iI0YyQUI2MiIgc3Ryb2tlLXdpZHRoPSI3IiBzdHJva2UtbGluZWNhcD0icm91bmQiIHN0cm9rZS1saW5lam9pbj0icm91bmQiLz48L3N2Zz4='
)]
class BloxentQuotes extends Extension
{
    private const string PATH = 'extensions/Others/BloxentQuotes/database/migrations';

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'page', 'type' => 'placeholder', 'label' => new HtmlString('Quotes, contracts and prices by the hour stand under <a href="'.e(url('/admin/bloxent-quotes')).'" style="text-decoration: underline">Quotes</a>.')],
            ['name' => 'ask', 'label' => 'Customers can ask for a quote', 'type' => 'checkbox', 'default' => true, 'required' => false, 'description' => 'In their account, and in the cart with everything that lies in it.'],
            ['name' => 'days', 'label' => 'A quote is good for', 'type' => 'number', 'suffix' => 'days', 'default' => 14, 'min_value' => 1, 'max_value' => 365, 'required' => true],
            ['name' => 'sign', 'label' => 'Numbers begin with', 'type' => 'text', 'default' => 'Q-', 'required' => false, 'validation' => ['nullable', 'max:8', 'regex:/^[A-Za-z0-9\/-]*$/'], 'description' => 'Q- gives Q-2027-0001.'],
            ['name' => 'colour', 'label' => 'Colour on paper', 'type' => 'text', 'default' => '#3b3f8f', 'required' => false, 'validation' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'description' => 'Like #3b3f8f, for the PDF.'],
            ['name' => 'foot', 'label' => 'At the foot of the PDF', 'type' => 'textarea', 'required' => false, 'description' => 'Company, address, tax number.'],
            ['name' => 'give', 'label' => 'Customers can give a service to somebody else', 'type' => 'checkbox', 'default' => true, 'required' => false],
            ['name' => 'wait', 'label' => 'But not in the first', 'type' => 'number', 'suffix' => 'days', 'default' => 14, 'min_value' => 0, 'max_value' => 365, 'required' => true, 'description' => 'So that nothing paid with a stolen card moves on.'],
        ];
    }

    public function boot(): void
    {
        View::addNamespace('bxquotes', __DIR__.'/resources/views');
        Lang::addNamespace('bxquotes', __DIR__.'/lang');
        foreach (['mine' => Mine::class, 'ask' => Ask::class, 'one' => One::class, 'bound' => Bound::class, 'rates' => Rates::class, 'hourly' => Hourly::class, 'clock' => Clock::class, 'give' => Give::class, 'take' => Take::class] as $name => $class) {
            Livewire::component("bxquotes.$name", $class);
        }
        Offers::$set = ['ask' => (bool) ($this->config('ask') ?? true), 'days' => min(365, max(1, (int) ($this->config('days') ?: 14))), 'sign' => (string) ($this->config('sign') ?? 'Q-'), 'foot' => trim((string) $this->config('foot')), 'colour' => (string) ($this->config('colour') ?: '#3b3f8f')];
        Hands::$on = (bool) ($this->config('give') ?? true);
        Hands::$wait = max(0, (int) ($this->config('wait') ?? 14));

        Event::listen('permissions', fn (): array => ['admin.bxquotes.view' => 'See quotes, contracts and prices by the hour', 'admin.bxquotes.write' => 'Write and send quotes', 'admin.bxquotes.update' => 'Change contracts and prices by the hour', 'admin.bxquotes.give' => 'Give a service to another customer']);

        Route::middleware(['web'])->group(function (): void {
            Route::get('/quote/{token}', One::class)->name('bxquotes.quote')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1,bxquotes-quote');
            Route::get('/quote/{token}/pdf', function (string $token) {
                $quote = Quote::where('token', $token)->whereIn('state', ['sent', 'accepted', 'declined', 'old'])->firstOrFail();

                return Paper::of($quote)->download(preg_replace('/[^A-Za-z0-9-]/', '-', (string) $quote->number).'.pdf');
            })->name('bxquotes.pdf')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1,bxquotes-pdf');
            Route::get('/by-the-hour', Rates::class)->name('bxquotes.rates');
            Route::get('/by-the-hour/{rate}', Hourly::class)->name('bxquotes.hourly')->whereNumber('rate');
        });
        Route::middleware(['web', 'auth'])->group(function (): void {
            Route::get('/account/quotes', Mine::class)->name('bxquotes.mine');
            Route::get('/account/quotes/new', Ask::class)->name('bxquotes.ask');
            Route::get('/services/{service}/contract', Bound::class)->name('bxquotes.contract')->whereNumber('service');
            Route::get('/services/{service}/hours', Clock::class)->name('bxquotes.clock')->whereNumber('service');
            Route::get('/services/{service}/give', Give::class)->name('bxquotes.give')->whereNumber('service');
            Route::get('/given/{token}', Take::class)->name('bxquotes.take')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1,bxquotes-take');
        });
        Event::listen('navigation.account', fn (): array => Auth::check() && (Offers::$set['ask'] || Quote::where('user_id', Auth::id())->exists() || Contract::where('user_id', Auth::id())->exists()) ? [['name' => __('bxquotes::t.menu'), 'route' => 'bxquotes.mine', 'icon' => 'ri-draft', 'priority' => 63]] : []);
        Event::listen('navigation', fn (): array => Rate::where('on', true)->exists() ? [['name' => __('bxquotes::t.by_hour'), 'route' => 'bxquotes.rates', 'icon' => 'ri-time', 'priority' => 45]] : []);

        on('render', function ($component) {
            $ours = match (true) {
                $component instanceof Hourly => null,
                $component instanceof Show => fn (): string => self::onService($component->service),
                $component instanceof Cart => fn (): string => self::inCart(),
                $component instanceof Checkout => fn (): string => self::onProduct($component->product->id),
                $component instanceof Cancel => fn (): string => self::onLeaving($component->service),
                default => null,
            };

            return $ours === null ? null : function (string $html, callable $replace) use ($ours, $component): void {
                $more = $ours();
                $at = strrpos($html, '</');
                if ($more === '' || $at === false) {
                    return;
                }
                // Who is bound cannot use the usual box: there stands when it ends, and where.
                $replace($component instanceof Cancel ? '<div>'.$more.'</div>' : substr($html, 0, $at).$more.substr($html, $at));
            };
        });

        Event::listen(ServiceCreated::class, fn (ServiceCreated $event) => Contracts::made($event->service));
        Event::listen(ServiceUpdated::class, function (ServiceUpdated $event): void {
            Contracts::changed($event->service);
            Hours::changed($event->service);
        });
        Event::listen('eloquent.creating: '.ServiceCancellation::class, fn (ServiceCancellation $new) => Contracts::guard($new));
        Event::listen('eloquent.creating: '.ServiceUpgrade::class, function (ServiceUpgrade $new): void {
            if (Meter::where('service_id', $new->service_id)->where('state', '!=', 'done')->exists()) {
                throw new Refused('hourly_first');
            }
        });

        // What Guard asks when somebody wants their data, or wants to be forgotten.
        Event::listen('bxguard.data', fn (User $user): array => ['quotes' => Quote::with('lines', 'words')->where('user_id', $user->id)->get()->toArray(), 'contracts' => Contract::where('user_id', $user->id)->get()->toArray(), 'services_given' => Hand::where('from_id', $user->id)->orWhere('to_id', $user->id)->get(['service_id', 'state', 'created_at'])->toArray()]);
        Event::listen('bxguard.forget', function (User $user): void {
            Word::whereIn('quote_id', Quote::where('user_id', $user->id)->select('id'))->delete();
            Quote::where('user_id', $user->id)->where('state', '!=', 'accepted')->delete();
            // What was agreed belongs to the bills, and stays as long as they do, without a name.
            Quote::where('user_id', $user->id)->get()->each(fn (Quote $one) => $one->update(['name' => null, 'email' => null, 'company' => null, 'note' => null, 'said' => null, 'signed' => ['name' => null] + (array) $one->signed, 'user_id' => null]));
            Hand::where('from_id', $user->id)->where('state', 'open')->update(['state' => 'back', 'token' => null, 'email' => null]);
        });

        if (app()->runningInConsole()) {
            Schedule::call(fn () => Hours::run())->name('bxquotes-hours')->everyFiveMinutes()->withoutOverlapping(30)->onOneServer();
            Schedule::call(fn () => Contracts::run())->name('bxquotes-contracts')->hourly()->withoutOverlapping(60)->onOneServer();
            Schedule::call(function (): void {
                Offers::daily();
                Hands::tidy();
            })->name('bxquotes-daily')->dailyAt('08:40')->withoutOverlapping(60)->onOneServer();
        }
    }

    /** What stands at the end of the page of a service. */
    public static function onService(Service $service): string
    {
        if ($service->user_id !== Auth::id() || $service->status === Service::STATUS_CANCELLED) {
            return '';
        }
        $contract = Contract::where('service_id', $service->id)->whereNotNull('starts_at')->first();
        $offers = $contract?->binds() ? collect() : Contracts::offered($service);
        $meter = Meter::where('service_id', $service->id)->where('state', '!=', 'done')->first();
        $give = Hands::$on && (Hands::open($service) || Hands::stops($service) === null);

        return $contract || $offers->isNotEmpty() || $meter || $give ? view('bxquotes::on-service', compact('service', 'contract', 'offers', 'meter', 'give'))->render() : '';
    }

    public static function inCart(): string
    {
        if (\App\Classes\Cart::items()->isEmpty()) {
            return '';
        }
        $rules = Contracts::inCart();
        Contracts::shown($rules);

        return $rules || Offers::$set['ask'] ? view('bxquotes::in-cart', ['rules' => $rules, 'names' => \App\Classes\Cart::items()->pluck('product.name', 'product_id'), 'ask' => Offers::$set['ask']])->render() : '';
    }

    public static function onProduct(int $product): string
    {
        $rule = Contracts::must($product);
        $rate = Rate::with('plan')->where(['on' => true, 'product_id' => $product])->first();
        $rate = $rate?->plan?->price()->available ? $rate : null;

        return $rule || $rate ? view('bxquotes::on-product', compact('rule', 'rate'))->render() : '';
    }

    public static function onLeaving(Service $service): string
    {
        $contract = $service->user_id === Auth::id() && $service->expires_at ? Contract::with('service.plan')->where('service_id', $service->id)->whereNotNull('starts_at')->first() : null;

        return $contract ? view('bxquotes::on-leaving', ['contract' => $contract, 'day' => $contract->leave_at ?? Contracts::earliest($contract, $service)])->render() : '';
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        // Servers by the hour get a date, or they would run for ever.
        rescue(fn () => Hours::handOver());
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}
