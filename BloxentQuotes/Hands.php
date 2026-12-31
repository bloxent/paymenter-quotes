<?php

namespace Paymenter\Extensions\Others\BloxentQuotes;

use App\Helpers\NotificationHelper;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentQuotes\Jobs\Owner;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Contract;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Hand;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Meter;

/** A service goes to another person, with its server, its paid days and its contract. */
class Hands
{
    public static bool $on = true;

    /** Days after the first payment, so that nothing paid with a stolen card moves on. */
    public static int $wait = 14;

    public static function stops(Service $service, bool $team = false): ?string
    {
        return match (true) {
            ! self::$on && ! $team => 'no_giving',
            $service->status !== Service::STATUS_ACTIVE => 'not_active',
            $service->cancellation()->exists() => 'leaving',
            (bool) $service->subscription_id => 'subscription',
            $service->invoices()->where('status', 'pending')->exists() => 'open_bill',
            Meter::where('service_id', $service->id)->where('state', '!=', 'done')->exists() => 'hourly_first',
            Schema::hasTable('ext_bloxent_trials_takes') && DB::table('ext_bloxent_trials_takes')->where('service_id', $service->id)->whereIn('state', ['runs', 'stopped'])->exists() => 'trial',
            ! $team && $service->created_at->gt(now()->subDays(self::$wait)) => 'young',
            default => null,
        };
    }

    public static function no(string $why): Refused
    {
        return new Refused($why, ['days' => self::$wait]);
    }

    public static function open(Service $service): ?Hand
    {
        return Hand::where(['service_id' => $service->id, 'state' => 'open'])->where('dies_at', '>', now())->first();
    }

    /** The letter goes out whether the address is known here or not, and nobody is told which. */
    public static function give(Service $service, User $by, string $email): Hand
    {
        $token = Str::random(48);
        $hand = DB::transaction(function () use ($service, $by, $email, $token): Hand {
            $service = Service::whereKey($service->id)->lockForUpdate()->firstOrFail();
            if ($why = self::stops($service)) {
                throw self::no($why);
            }
            if ($service->user_id !== $by->id || Str::lower($email) === Str::lower($by->email)) {
                throw new Refused('own_address');
            }
            if (self::open($service)) {
                throw new Refused('given_already');
            }
            if (Hand::where('from_id', $by->id)->where('created_at', '>', now()->subDay())->count() >= 5) {
                throw new Refused('slow');
            }

            return Hand::create(['service_id' => $service->id, 'from_id' => $by->id, 'email' => $email, 'token' => hash('sha256', $token), 'dies_at' => now()->addDays(7)]);
        });
        NotificationHelper::sendSystemEmailNotification('Somebody wants to give you a service', '<p>Hello,</p><p>{{ $from }} wants to give you {{ $what }} at {{ $shop }}. It moves to your account with everything in it, and with its next bills.</p><p>Look at it first. Nothing happens until you say yes.</p><p><a href="{{ $link }}">Look at it</a></p><p>The link works for 7 days. If you do not know {{ $from }}, throw this letter away.</p>', email: $email, data: ['from' => $by->name, 'what' => $service->product->name, 'shop' => config('app.name'), 'link' => route('bxquotes.take', $token)]);
        NotificationHelper::sendNotification('bxquotes_offers', ['name' => $by->first_name ?: $by->name, 'what' => $service->label, 'text' => $email, 'link' => route('bxquotes.give', $service)], $by);

        return $hand;
    }

    public static function find(string $token): ?Hand
    {
        return Hand::with(['service.product', 'service.plan', 'service.currency', 'from'])->where('token', hash('sha256', $token))->where('state', 'open')->where('dies_at', '>', now())->first();
    }

    public static function end(Hand $hand, string $how): void
    {
        Hand::whereKey($hand->id)->where('state', 'open')->update(['state' => $how, 'token' => null, 'email' => null, 'updated_at' => now()]);
    }

    public static function take(Hand $hand, User $to): Service
    {
        [$service, $from] = DB::transaction(function () use ($hand, $to): array {
            $hand = Hand::whereKey($hand->id)->lockForUpdate()->firstOrFail();
            if ($hand->state !== 'open' || $hand->dies_at->isPast()) {
                throw new Refused('not_open');
            }
            $service = Service::whereKey($hand->service_id)->lockForUpdate()->with('product')->firstOrFail();
            if ($service->user_id !== $hand->from_id) {
                throw new Refused('not_open');
            }
            $from = self::move($service, $to, false);
            $hand->update(['state' => 'done', 'to_id' => $to->id, 'token' => null, 'email' => null]);

            return [$service, $from];
        });
        self::after($service, $from, $to);

        return $service;
    }

    /** The team does it, for people who asked for it. */
    public static function byTeam(Service $service, User $to): void
    {
        $from = DB::transaction(function () use ($service, $to): User {
            $service = Service::whereKey($service->id)->lockForUpdate()->with('product')->firstOrFail();
            $from = self::move($service, $to, true);
            Hand::where(['service_id' => $service->id, 'state' => 'open'])->update(['state' => 'back', 'token' => null, 'email' => null]);
            Hand::create(['service_id' => $service->id, 'from_id' => $from->id, 'to_id' => $to->id, 'state' => 'done', 'team' => true]);

            return $from;
        });
        self::after($service->fresh(), $from, $to);
    }

    private static function move(Service $service, User $to, bool $team): User
    {
        if ($why = self::stops($service, $team)) {
            throw self::no($why);
        }
        if ($service->user_id === $to->id) {
            throw new Refused('own_address');
        }
        if (config('settings.mail_must_verify') && ! $to->hasVerifiedEmail()) {
            throw new Refused('verify');
        }
        $limit = (int) $service->product->per_user_limit;
        if (! $team && $limit > 0 && $to->services()->where('product_id', $service->product_id)->where('status', '!=', 'cancelled')->count() >= $limit) {
            throw new Refused('enough');
        }
        $from = $service->user;
        // An order of their own: whoever has to be looked at first, is asked here as well.
        $order = new Order(['user_id' => $to->id, 'currency_code' => $service->currency_code]);
        $order->send_create_email = false;
        $order->save();
        $service->update(['user_id' => $to->id, 'order_id' => $order->id, 'billing_agreement_id' => null]);
        Contract::where('service_id', $service->id)->update(['user_id' => $to->id]);
        // Friends of the one before have nothing to do in it any more.
        Schema::hasTable('ext_bloxent_services_seats') && DB::table('ext_bloxent_services_seats')->where('service_id', $service->id)->delete();

        return $from;
    }

    private static function after(Service $service, User $from, User $to): void
    {
        event('bloxent.service.moved', [$service, $from, $to]);
        $service->product->server && Owner::dispatch($service);
        NotificationHelper::sendNotification('bxquotes_given', ['name' => $from->first_name ?: $from->name, 'what' => $service->label, 'text' => $to->name, 'link' => route('services')], $from);
    }

    public static function tidy(): void
    {
        Hand::where('state', 'open')->where('dies_at', '<', now())->update(['state' => 'old', 'token' => null, 'email' => null]);
    }
}
