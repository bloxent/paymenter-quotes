<?php

namespace Paymenter\Extensions\Others\BloxentQuotes;

use App\Classes\Cart;
use App\Classes\Price;
use App\Helpers\NotificationHelper;
use App\Models\Service;
use App\Models\ServiceCancellation;
use App\Models\User;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Contract;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Rule;

/** Services that are bound for a time. Paymenter goes on writing their bills; here is written when somebody can leave. */
class Contracts
{
    /** Said yes to in another place than the cart. */
    private static ?Rule $agreed = null;

    /** We ourselves tell Paymenter that a service ends. */
    private static bool $ours = false;

    /** What everybody agrees to who orders this. */
    public static function must(?int $product): ?Rule
    {
        return $product === null ? null : Rule::where(['on' => true, 'how' => 'must'])->orderBy('id')->get()->first(fn (Rule $one): bool => $one->covers($product));
    }

    /** What stands in the cart, and is agreed to with the order. @return array<int, Rule> */
    public static function inCart(): array
    {
        $all = [];
        foreach (Cart::items() as $item) {
            if ($item->plan?->type === 'recurring' && ($rule = self::must($item->product_id))) {
                $all[$item->product_id] = $rule;
            }
        }

        return $all;
    }

    /** Only who has read it is bound by it. */
    public static function shown(array $rules): void
    {
        session()->put('bxquotes-read', array_map(self::mark(...), $rules));
    }

    private static function mark(Rule $rule): string
    {
        return $rule->id.':'.$rule->updated_at?->timestamp;
    }

    public static function with(?Rule $rule, Closure $do): mixed
    {
        [$before, self::$agreed] = [self::$agreed, $rule];
        try {
            return $do();
        } finally {
            self::$agreed = $before;
        }
    }

    public static function made(Service $service): void
    {
        $rule = self::$agreed;
        if (! $rule && Auth::id() !== null && Auth::id() === $service->user_id) {
            $rule = self::fromCart($service);
        }
        $rule && $service->plan?->type === 'recurring' && self::bind($service, $rule);
    }

    public static function fromCart(Service $service): ?Rule
    {
        $rule = self::inCart()[$service->product_id] ?? null;

        return $rule && (session('bxquotes-read')[$service->product_id] ?? null) === self::mark($rule) ? $rule : null;
    }

    private static function bind(Service $service, Rule $rule, ?float $before = null): Contract
    {
        $contract = Contract::updateOrCreate(['service_id' => $service->id], $rule->only(['months', 'notice', 'after', 'again', 'text', 'name']) + ['user_id' => $service->user_id, 'rule_id' => $rule->id, 'less' => $before === null ? 0 : $rule->less, 'before' => $before, 'starts_at' => null, 'ends_at' => null, 'leave_at' => null, 'said_at' => null, 'told_at' => null]);
        self::changed($service);

        return $contract;
    }

    /** It begins with the day the first bill is paid, and ends when the last paid time is over. */
    public static function changed(Service $service): void
    {
        $contract = Contract::where('service_id', $service->id)->first();
        if (! $contract || $service->status !== Service::STATUS_ACTIVE || ! $service->expires_at) {
            return;
        }
        if (! $contract->starts_at) {
            $ends = today()->addMonthsNoOverflow($contract->months);
            $contract->fill(['starts_at' => today(), 'ends_at' => $ends]);
            $contract->leave_at = $contract->after === 'end' ? self::round($service, $ends) : null;
            $contract->save();
        }
        self::finish($contract, $service);
    }

    /** The first day on which a paid time ends, from this day on. A bill is never cut in the middle. */
    private static function round(Service $service, Carbon $from): Carbon
    {
        $day = $service->expires_at->copy();
        // Months are not all as long as each other: some days earlier is the same day.
        for ($at = 0; $at < 1200 && $day->lt($from->copy()->subDays(3)); $at++) {
            $day = $day->{'add'.ucfirst($service->plan->billing_unit).'s'}($service->plan->billing_period);
        }

        return $day;
    }

    /** The first day somebody can leave who says so today. */
    public static function earliest(Contract $contract, ?Service $service = null): Carbon
    {
        $service ??= $contract->service;
        $notice = today()->addDays($contract->notice);
        $day = $contract->ends_at->copy();
        if ($contract->after === 'again') {
            while ($day->lt($notice)) {
                $day = $day->addMonthsNoOverflow($contract->again);
            }
        } elseif ($day->lt($notice)) {
            $day = $notice;
        }

        return self::round($service, $day);
    }

    /** The last day on which leaving still counts for the end that comes next. */
    public static function until(Contract $contract): ?Carbon
    {
        return $contract->after === 'again' && $contract->ends_at ? $contract->ends_at->copy()->subDays($contract->notice) : null;
    }

    public static function leave(Contract $contract, User $user): Contract
    {
        $contract = DB::transaction(function () use ($contract): Contract {
            $contract = Contract::whereKey($contract->id)->lockForUpdate()->with('service.plan')->firstOrFail();
            if (! $contract->ends_at || $contract->service->status === Service::STATUS_CANCELLED || $contract->service->cancellation()->exists()) {
                throw new Refused('not_open');
            }
            if (! $contract->leave_at) {
                $contract->update(['leave_at' => self::earliest($contract), 'said_at' => now()]);
            }

            return $contract;
        });
        self::tell($contract, 'leaves', $contract->leave_at);
        self::finish($contract, $contract->service);

        return $contract;
    }

    /** Changed their mind. */
    public static function stay(Contract $contract): void
    {
        DB::transaction(function () use ($contract): void {
            $contract = Contract::whereKey($contract->id)->lockForUpdate()->with('service')->firstOrFail();
            if ($contract->after === 'end' || ! $contract->leave_at || $contract->service->status !== Service::STATUS_ACTIVE || $contract->service->expires_at?->isPast()) {
                throw new Refused('not_open');
            }
            $contract->update(['leave_at' => null, 'said_at' => null]);
            ServiceCancellation::where(['service_id' => $contract->service_id, 'type' => 'end_of_period'])->get()->each->delete();
        });
    }

    /** The last time is paid: from here on Paymenter knows how to end it. */
    private static function finish(Contract $contract, Service $service): void
    {
        if (! $contract->leave_at || ! $service->expires_at || $service->expires_at->lt($contract->leave_at) || $service->cancellation()->exists()) {
            return;
        }
        self::$ours = true;
        try {
            ServiceCancellation::create(['service_id' => $service->id, 'type' => 'end_of_period', 'reason' => $contract->after === 'end' ? 'The contract is over' : 'The customer ended the contract on '.$contract->said_at?->toDateString()]);
        } finally {
            self::$ours = false;
        }
    }

    /** Somebody wants to cancel past us. The team can. */
    public static function guard(ServiceCancellation $new): void
    {
        $user = Auth::user();
        if (self::$ours || ! $user || $user->role_id !== null) {
            return;
        }
        $contract = Contract::with('service')->where('service_id', $new->service_id)->first();
        if ($contract?->starts_at && $contract->service?->expires_at && $contract->service->status !== Service::STATUS_CANCELLED) {
            throw new Refused('bound', ['day' => ($contract->leave_at ?? self::earliest($contract))->isoFormat('LL')]);
        }
    }

    /** Longer for less: what the shop offers for a service that runs. */
    public static function offered(Service $service): \Illuminate\Support\Collection
    {
        if (self::stops($service)) {
            return collect();
        }

        return Rule::where(['on' => true, 'how' => 'offer'])->orderBy('months')->get()->filter(fn (Rule $one): bool => $one->covers($service->product_id) && ! ($one->less > 0 && $service->subscription_id))->values();
    }

    private static function stops(Service $service): ?string
    {
        return match (true) {
            $service->status !== Service::STATUS_ACTIVE, ! $service->expires_at, $service->expires_at->isPast(), $service->plan?->type !== 'recurring', $service->cancellation()->exists() => 'not_open',
            // A code that ends would count the price anew.
            $service->coupon && $service->coupon->recurring > 1 => 'not_open',
            ($has = Contract::where('service_id', $service->id)->first()) && ($has->leave_at || $has->binds()) => 'has_one',
            default => null,
        };
    }

    public static function less(Service $service, Rule $rule): float
    {
        return round((float) $service->price * (1 - $rule->less / 100), 2);
    }

    public static function sign(Service $service, Rule $rule, float $price): Contract
    {
        return DB::transaction(function () use ($service, $rule, $price): Contract {
            $service = Service::whereKey($service->id)->lockForUpdate()->with('plan', 'coupon')->firstOrFail();
            if ($why = self::stops($service)) {
                throw new Refused($why);
            }
            if ($service->invoices()->where('status', 'pending')->exists()) {
                throw new Refused('open_bill');
            }
            $rule = self::offered($service)->firstWhere('id', $rule->id) ?? throw new Refused('gone', ['what' => $rule->name]);
            $new = self::less($service, $rule);
            if (abs($new - $price) >= 0.005) {
                throw new Refused('changed');
            }
            $before = (float) $service->price;
            $new < $before && $service->update(['price' => $new]);

            return self::bind($service, $rule, $before);
        });
    }

    /** The team lets somebody go. Afterwards the service can be cancelled like any other. */
    public static function free(Contract $contract): void
    {
        $contract->delete();
    }

    /** Every hour. */
    public static function run(): void
    {
        Contract::with('service.plan', 'user')->whereNotNull('starts_at')->whereNull('leave_at')->where('after', 'again')->where('ends_at', '<=', today()->addDays(120))->lazyById(100)->each(fn (Contract $one) => rescue(function () use ($one): void {
            if ($one->service?->status === Service::STATUS_CANCELLED) {
                return;
            }
            if ($one->ends_at->lte(today())) {
                while ($one->ends_at->lte(today())) {
                    $one->ends_at = $one->ends_at->copy()->addMonthsNoOverflow($one->again);
                }
                $one->told_at = null;
                $one->save();
            }
            $last = self::until($one);
            if (! $one->told_at && today()->gte($last->copy()->subDays(14)) && today()->lte($last)) {
                $one->update(['told_at' => now()]);
                self::tell($one, 'again', $last, $one->again.' '.Str::plural('month', $one->again));
            }
        }));
        Contract::with('service.plan')->whereNotNull('leave_at')->whereHas('service', fn ($all) => $all->where('status', Service::STATUS_ACTIVE)->whereDoesntHave('cancellation'))->lazyById(100)->each(fn (Contract $one) => rescue(fn () => self::finish($one, $one->service)));
    }

    private static function tell(Contract $contract, string $what, Carbon $day, string $text = ''): void
    {
        $contract->loadMissing('user', 'service.product');
        $contract->user && NotificationHelper::sendNotification("bxquotes_$what", ['name' => $contract->user->first_name ?: $contract->user->name, 'what' => $contract->service->label, 'day' => $day->format('j F Y'), 'text' => $text, 'link' => route('bxquotes.contract', $contract->service_id)], $contract->user);
    }

    public static function money(Service $service, float $sum): string
    {
        return (new Price(['price' => $sum * $service->quantity, 'currency' => $service->currency]))->format($sum * $service->quantity);
    }
}
