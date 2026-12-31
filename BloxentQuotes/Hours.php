<?php

namespace Paymenter\Extensions\Others\BloxentQuotes;

use App\Classes\Price;
use App\Helpers\ExtensionHelper;
use App\Helpers\NotificationHelper;
use App\Jobs\Server\CreateJob;
use App\Jobs\Server\SuspendJob;
use App\Jobs\Server\TerminateJob;
use App\Jobs\Server\UnsuspendJob;
use App\Models\Credit;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Meter;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Rate;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Usage;

/**
 * Servers paid by the hour, from the credit. The service has no date of its own, so Paymenter writes no bills for it.
 * Time is counted here every few minutes, taken from the credit once a day, and stands on one bill for each month.
 */
class Hours
{
    /** We ourselves change the service. */
    private static bool $ours = false;

    public static function money(float $sum, string $currency): string
    {
        $is = Currency::find($currency);

        // An hour can cost less than a cent.
        return $sum > 0 && $sum < 0.1 ? rtrim($is?->prefix.rtrim(number_format($sum, 4, '.', ''), '0').$is?->suffix) : (new Price(['price' => $sum, 'currency' => $is]))->format($sum);
    }

    public static function credit(User $user, string $currency): float
    {
        return (float) Credit::where(['user_id' => $user->id, 'currency_code' => $currency])->value('amount');
    }

    /** What is counted and not taken yet, in all servers of a person. */
    public static function owed(User $user, string $currency): float
    {
        return (float) Usage::whereNull('ext_bxquotes_usage.invoice_id')->join('ext_bxquotes_meters as m', 'm.id', '=', 'meter_id')->join('services as s', 's.id', '=', 'm.service_id')->where('m.user_id', $user->id)->where('s.currency_code', $currency)->sum(DB::raw('`sum` - taken'));
    }

    /** What all of it costs in an hour, right now. */
    public static function speed(User $user, string $currency): float
    {
        return (float) Meter::with('service')->where('user_id', $user->id)->whereIn('state', ['runs', 'rests'])->get()->filter(fn (Meter $one): bool => $one->service?->currency_code === $currency)->sum(fn (Meter $one): float => $one->now());
    }

    public static function refusal(User $user, Rate $rate, float $hour, string $currency): ?Refused
    {
        $product = $rate->product;
        $needs = max(0.01, round($hour * $rate->least, 2));

        return match (true) {
            config('settings.mail_must_verify') && ! $user->hasVerifiedEmail() => new Refused('verify'),
            $product->stock !== null && $product->stock < 1 => new Refused('sold_out', ['what' => $product->name]),
            $product->per_user_limit > 0 && $user->services()->where('product_id', $product->id)->where('status', '!=', 'cancelled')->count() >= $product->per_user_limit => new Refused('enough'),
            $rate->most > 0 && Meter::where(['user_id' => $user->id, 'rate_id' => $rate->id])->where('state', '!=', 'done')->count() >= $rate->most => new Refused('enough'),
            Meter::where(['user_id' => $user->id, 'state' => 'empty'])->exists() => new Refused('empty_first'),
            self::credit($user, $currency) - self::owed($user, $currency) < $needs => new Refused('too_little', ['sum' => self::money($needs, $currency), 'hours' => $rate->least]),
            default => null,
        };
    }

    /** @param array<string, mixed> $answers @param list<array{option: int, value: int}> $choices @param list<array{key: string, name: string, value: string}> $texts */
    public static function start(User $user, Rate $rate, string $currency, array $answers, array $choices, array $texts): Meter
    {
        return DB::transaction(function () use ($user, $rate, $currency, $answers, $choices, $texts): Meter {
            User::whereKey($user->id)->lockForUpdate()->first();
            $rate = Rate::whereKey($rate->id)->where('on', true)->with('plan')->first() ?? throw new Refused('gone', ['what' => $rate->product->name]);
            $product = Product::whereKey($rate->product_id)->lockForUpdate()->first();
            $rate->setRelation('product', $product);
            $order = Order::create(['user_id' => $user->id, 'currency_code' => $currency]);
            $service = $order->services()->create(['user_id' => $user->id, 'currency_code' => $currency, 'product_id' => $product->id, 'plan_id' => $rate->plan_id, 'price' => 0, 'quantity' => 1]);
            foreach ($answers as $key => $value) {
                $service->properties()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
            foreach ($texts as $one) {
                $service->properties()->updateOrCreate(['key' => $one['key']], ['name' => $one['name'], 'value' => $one['value']]);
            }
            foreach ($choices as $one) {
                $service->configs()->create(['config_option_id' => $one['option'], 'config_value_id' => $one['value']]);
            }
            $month = (float) $service->refresh()->calculatePrice();
            $hour = $rate->hour($month);
            $service->status = Service::STATUS_CANCELLED; // Does not count against its own limit.
            $service->saveQuietly();
            if ($month <= 0) {
                throw new Refused('gone', ['what' => $product->name]);
            }
            if ($no = self::refusal($user, $rate, $hour, $currency)) {
                throw $no;
            }
            $product->stock !== null && $product->decrement('stock');
            $meter = Meter::create(['service_id' => $service->id, 'user_id' => $user->id, 'rate_id' => $rate->id, 'state' => 'runs', 'month' => $month, 'hour' => $hour, 'cap' => $rate->cap, 'idle' => $rate->idle, 'keep' => $rate->keep, 'at' => now()]);
            // What it costs in a month, for whoever wants to stay.
            self::quietly(fn () => $service->update(['price' => $month, 'status' => Service::STATUS_ACTIVE]));
            $product->server && CreateJob::dispatch($service)->afterCommit();

            return $meter;
        });
    }

    private static function quietly(Closure $do): mixed
    {
        [$before, self::$ours] = [self::$ours, true];
        try {
            return $do();
        } finally {
            self::$ours = $before;
        }
    }

    /** The newest state of it, with nobody else at it. */
    private static function hold(Meter $meter, Closure $do): mixed
    {
        return DB::transaction(function () use ($meter, $do): mixed {
            // The person first, always, so that two servers of one person never wait for each other.
            User::whereKey($meter->user_id)->lockForUpdate()->first();

            return $do(Meter::whereKey($meter->id)->lockForUpdate()->with(['service.product', 'service.plan', 'user'])->firstOrFail());
        });
    }

    /** Writes down the time since the last look, month by month. */
    public static function count(Meter $meter): void
    {
        $now = now()->startOfSecond();
        if (in_array($meter->state, ['runs', 'rests'], true)) {
            for ($from = $meter->at->copy(); $from->lt($now); $from = $to) {
                $to = $from->copy()->startOfMonth()->addMonth()->min($now);
                $seconds = (int) $from->diffInSeconds($to);
                $usage = Usage::firstOrCreate(['meter_id' => $meter->id, 'month' => $from->format('Y-m')], ['on' => 0, 'off' => 0, 'sum' => 0, 'taken' => 0]);
                $sum = $usage->sum + $seconds / 3600 * $meter->now();
                $usage->update([$meter->state === 'runs' ? 'on' : 'off' => $usage->{$meter->state === 'runs' ? 'on' : 'off'} + $seconds, 'sum' => $meter->cap ? min($sum, max($meter->month, $usage->sum)) : $sum]);
            }
        }
        $meter->update(['at' => $now]);
    }

    /** From the credit, whole cents. False: it was not enough. */
    private static function take(Meter $meter): bool
    {
        $credit = Credit::where(['user_id' => $meter->user_id, 'currency_code' => $meter->service->currency_code])->lockForUpdate()->first();
        $cents = $credit ? (int) round((float) $credit->amount * 100) : 0;
        $whole = true;
        $all = 0;
        foreach ($meter->usage()->whereNull('invoice_id')->get() as $usage) {
            $over = $meter->state === 'done' || $usage->month < now()->format('Y-m');
            $due = (int) ($over ? round($usage->sum * 100) : floor($usage->sum * 100 + 1e-6)) - (int) round($usage->taken * 100);
            $now = min($due, $cents - $all);
            $whole = $whole && $now >= $due;
            if ($now > 0) {
                $usage->update(['taken' => round($usage->taken + $now / 100, 2)]);
                $all += $now;
            }
        }
        if ($all > 0) {
            $credit->amount = round(($cents - $all) / 100, 2);
            $credit->save();
        }

        return $whole;
    }

    /** The customer turns it off, and pays only for the place it takes. */
    public static function rest(Meter $meter): void
    {
        self::hold($meter, function (Meter $meter): void {
            if ($meter->state !== 'runs') {
                throw new Refused('not_open');
            }
            self::count($meter);
            $meter->update(['state' => 'rests']);
            self::quietly(fn () => $meter->service->update(['status' => Service::STATUS_SUSPENDED]));
            $meter->service->product->server && SuspendJob::dispatch($meter->service, false)->afterCommit();
        });
    }

    public static function wake(Meter $meter): void
    {
        self::hold($meter, function (Meter $meter): void {
            if (! in_array($meter->state, ['rests', 'empty'], true)) {
                throw new Refused('not_open');
            }
            self::count($meter);
            $has = self::credit($meter->user, $meter->service->currency_code) - self::owed($meter->user, $meter->service->currency_code);
            if ($has < $meter->hour) {
                throw new Refused('too_little', ['sum' => self::money(max(0.01, round($meter->hour - min(0, $has) + 0.005, 2)), $meter->service->currency_code), 'hours' => 1]);
            }
            self::take($meter);
            $meter->update(['state' => 'runs', 'empty_at' => null, 'told_at' => null]);
            self::quietly(fn () => $meter->service->update(['status' => Service::STATUS_ACTIVE]));
            $meter->service->product->server && UnsuspendJob::dispatch($meter->service)->afterCommit();
        });
    }

    /** From now on by the month. The bill is written, and when it is paid the clock stops. */
    public static function monthly(Meter $meter): Invoice
    {
        return self::hold($meter, function (Meter $meter): Invoice {
            $service = $meter->service;
            if ($meter->state === 'done' || $service->status === Service::STATUS_CANCELLED) {
                throw new Refused('not_open');
            }
            if ($open = $service->invoices()->where('status', 'pending')->first()) {
                return $open;
            }
            $invoice = Invoice::create(['user_id' => $service->user_id, 'status' => Invoice::STATUS_PENDING, 'due_at' => now()->addDays(3), 'currency_code' => $service->currency_code]);
            $invoice->items()->create(['reference_id' => $service->id, 'reference_type' => Service::class, 'price' => $service->price, 'quantity' => 1, 'description' => $service->description]);
            $meter->update(['invoice_id' => $invoice->id]);

            return $invoice;
        });
    }

    /** Somebody else changed the service: Paymenter after a payment, the team, or the customer who cancels. */
    public static function changed(Service $service): void
    {
        if (self::$ours || ! $service->wasChanged(['status', 'expires_at', 'user_id'])) {
            return;
        }
        $meter = Meter::where('service_id', $service->id)->where('state', '!=', 'done')->first();
        $meter && self::hold($meter, function (Meter $meter) use ($service): void {
            self::count($meter);
            if ($service->status === Service::STATUS_CANCELLED || $service->expires_at) {
                self::close($meter);
            } elseif ($service->status === Service::STATUS_SUSPENDED && $meter->state === 'runs') {
                $meter->update(['state' => 'held']);
            } elseif ($service->status === Service::STATUS_ACTIVE && $meter->state !== 'runs') {
                $meter->update(['state' => 'runs', 'empty_at' => null]);
            }
        });
    }

    private static function close(Meter $meter): void
    {
        $meter->update(['state' => 'done']);
        self::take($meter);
    }

    /** Every five minutes. One that fails does not hold up the others. */
    public static function run(): void
    {
        $each = fn ($query, Closure $do) => $query->lazyById(100)->each(fn (Meter $one) => rescue(fn () => self::hold($one, $do)));
        $day = today()->toDateString();
        $daily = \Illuminate\Support\Facades\Cache::add("bxquotes-day-$day", 1, now()->addDays(2));
        $each(Meter::whereIn('state', ['runs', 'rests']), function (Meter $meter) use ($daily): void {
            if (! in_array($meter->state, ['runs', 'rests'], true)) {
                return;
            }
            self::count($meter);
            $code = $meter->service->currency_code;
            $left = self::credit($meter->user, $code) - self::owed($meter->user, $code);
            if ($left <= 0) {
                self::take($meter);
                self::dry($meter);

                return;
            }
            $daily && self::take($meter);
            $hours = ($speed = self::speed($meter->user, $code)) > 0 ? $left / $speed : INF;
            if ($hours > 72 && $meter->told_at) {
                $meter->update(['told_at' => null]);
            } elseif ($hours <= 48 && ! $meter->told_at && $meter->created_at->lt(now()->subHours(2))) {
                // One letter for all servers of a person.
                Meter::where('user_id', $meter->user_id)->whereIn('state', ['runs', 'rests'])->update(['told_at' => now()]);
                self::tell($meter, 'low', self::long((int) max(1, floor($hours))));
            }
        });
        $each(Meter::where('state', 'empty'), function (Meter $meter): void {
            if ($meter->state !== 'empty') {
                return;
            }
            if ($meter->service->status === Service::STATUS_CANCELLED) {
                self::close($meter);

                return;
            }
            $code = $meter->service->currency_code;
            if (self::credit($meter->user, $code) - self::owed($meter->user, $code) >= max(0.01, $meter->hour)) {
                self::wake($meter);
            } elseif (self::dies($meter)->isPast()) {
                $service = $meter->service;
                self::quietly(fn () => $service->update(['status' => Service::STATUS_CANCELLED]));
                $service->invoices()->where('status', 'pending')->get()->each(fn (Invoice $one) => $one->update(['status' => Invoice::STATUS_CANCELLED]));
                $service->product?->stock !== null && $service->product->increment('stock');
                $service->product?->server && TerminateJob::dispatch($service)->afterCommit();
                self::close($meter);
            }
        });
        // A bill for the month that nobody paid makes way.
        Meter::whereNotNull('invoice_id')->where('state', '!=', 'done')->lazyById(100)->each(function (Meter $one): void {
            $bill = Invoice::find($one->invoice_id);
            if ($bill?->status === Invoice::STATUS_PENDING && $bill->created_at->gt(now()->subDays(7)) || $bill?->transactions()->exists()) {
                return;
            }
            $bill?->status === Invoice::STATUS_PENDING && $bill->update(['status' => Invoice::STATUS_CANCELLED]);
            $one->update(['invoice_id' => null]);
        });
        self::bills();
    }

    public static function dies(Meter $meter): Carbon
    {
        return ($meter->empty_at ?? now())->copy()->addDays($meter->keep);
    }

    private static function dry(Meter $meter): void
    {
        $meter->update(['state' => 'empty', 'empty_at' => now()]);
        self::quietly(fn () => $meter->service->update(['status' => Service::STATUS_SUSPENDED]));
        $meter->service->product->server && SuspendJob::dispatch($meter->service, false)->afterCommit();
        self::tell($meter, 'empty', '', self::dies($meter));
    }

    public static function long(int $hours): string
    {
        return $hours >= 48 ? trans_choice('bxquotes::t.days', intdiv($hours, 24), ['count' => intdiv($hours, 24)]) : trans_choice('bxquotes::t.hours', $hours, ['count' => $hours]);
    }

    /** One bill for each person and month, for what was taken from the credit already. */
    public static function bills(): void
    {
        $rows = Usage::with('meter.service.product', 'meter.user')->whereNull('invoice_id')->where('month', '<', now()->format('Y-m'))->where('taken', '>', 0)->limit(2000)->get()
            ->filter(fn (Usage $one): bool => (bool) $one->meter?->user && $one->meter->service !== null);
        foreach ($rows->groupBy(fn (Usage $one): string => $one->meter->user_id.':'.$one->meter->service->currency_code.':'.$one->month) as $group) {
            rescue(fn () => DB::transaction(function () use ($group): void {
                $first = $group->first();
                User::whereKey($first->meter->user_id)->lockForUpdate()->first();
                foreach ($group as $one) {
                    $one->meter->setRelation('service', $one->meter->service);
                    self::take($one->meter);
                }
                $group = Usage::with('meter.service.product')->whereKey($group->modelKeys())->whereNull('invoice_id')->lockForUpdate()->get();
                // Somebody without credit: the bill waits until it is settled, or the server is gone.
                if ($group->isEmpty() || $group->contains(fn (Usage $one): bool => $one->meter->state !== 'done' && round($one->sum, 2) > $one->taken)) {
                    return;
                }
                $sum = round($group->sum('taken'), 2);
                $invoice = Invoice::create(['user_id' => $first->meter->user_id, 'status' => Invoice::STATUS_PENDING, 'due_at' => now(), 'currency_code' => $first->meter->service->currency_code]);
                $month = Carbon::createFromFormat('!Y-m', $first->month);
                foreach ($group as $one) {
                    // Without the service behind it: Paymenter would think that a month was paid.
                    $invoice->items()->create(['price' => $one->taken, 'quantity' => 1, 'description' => $one->meter->service->product->name.' (#'.$one->meter->service_id.'), '.$month->format('m/Y').': '.number_format($one->on / 3600, 1).' h'.($one->off ? ', off '.number_format($one->off / 3600, 1).' h' : '')]);
                }
                Usage::whereKey($group->modelKeys())->update(['invoice_id' => $invoice->id]);
                ExtensionHelper::addPayment($invoice->id, null, amount: $sum, isCreditTransaction: true);
            }));
        }
    }

    private static function tell(Meter $meter, string $what, string $text = '', ?Carbon $day = null): void
    {
        NotificationHelper::sendNotification("bxquotes_$what", ['name' => $meter->user->first_name ?: $meter->user->name, 'what' => $meter->service->label, 'text' => $text, 'day' => $day?->format('j F Y') ?? '', 'link' => route('account.credits')], $meter->user);
    }

    /** Before the extension goes: a service without a clock and without a date would run for ever. */
    public static function handOver(): void
    {
        Meter::with('service', 'user')->where('state', '!=', 'done')->lazyById(100)->each(function (Meter $one): void {
            self::hold($one, function (Meter $meter): void {
                self::count($meter);
                self::take($meter);
                if ($meter->service && ! $meter->service->expires_at && $meter->service->status !== Service::STATUS_CANCELLED) {
                    $meter->service->expires_at = today()->addDay();
                    $meter->service->saveQuietly();
                }
            });
        });
    }
}
