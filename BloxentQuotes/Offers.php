<?php

namespace Paymenter\Extensions\Others\BloxentQuotes;

use App\Classes\Price;
use App\Classes\Settings;
use App\Helpers\ExtensionHelper;
use App\Helpers\NotificationHelper;
use App\Jobs\Server\CreateJob;
use App\Models\CartItem;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Line;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Quote;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Rule;

/** Offers in writing: asked for, written, sent, and an order as soon as somebody says yes. */
class Offers
{
    /** @var array{ask: bool, days: int, sign: string, foot: string, colour: string} */
    public static array $set = ['ask' => true, 'days' => 14, 'sign' => 'Q-', 'foot' => '', 'colour' => '#3b3f8f'];

    /** What the shop itself takes for this, before tax is added: [each period, once]. Null when it has no price in this currency. */
    public static function normal(Product $product, Plan $plan, array $options, string $currency): ?array
    {
        $is = $plan->price($currency);
        if (! $is->available) {
            return null;
        }
        [$price, $setup] = [(float) $is->price, (float) $is->setup_fee];
        foreach ($product->configOptions as $option) {
            $value = collect($options)->first(fn ($one): bool => (int) ((array) $one)['option_id'] === $option->id);
            $child = in_array($option->type, ['text', 'number'], true) || ! $value ? null : $option->children->firstWhere('id', ((array) $value)['value'] ?? null);
            if ($child && ($more = $child->price(null, $plan->billing_period, $plan->billing_unit, $currency))->available) {
                $price += (float) $more->price;
                $setup += (float) $more->setup_fee;
            }
        }

        return [round($price, 2), round($setup, 2)];
    }

    /** With tax, as it will stand on the bill. */
    public static function price(Line $line, Quote $quote, ?User $user): Price
    {
        return new Price(['price' => $line->price, 'setup_fee' => $line->setup, 'currency' => $quote->currency], apply_exclusive_tax: true, tax: Settings::tax($user));
    }

    /** @param list<int>|null $chosen @return array{now: float, tax: float, later: array<string, float>} */
    public static function sums(Quote $quote, ?User $user, ?array $chosen = null): array
    {
        $now = $tax = 0.0;
        $later = [];
        foreach ($quote->lines as $line) {
            if ($line->optional && ! ($chosen === null ? $line->taken : in_array($line->id, $chosen, true))) {
                continue;
            }
            $price = self::price($line, $quote, $user);
            $now += (float) $price->total * $line->quantity;
            $tax += (float) $price->total_tax * $line->quantity;
            if ($line->repeats()) {
                $later[self::every($line->plan)] = ($later[self::every($line->plan)] ?? 0) + (float) $price->price * $line->quantity;
            }
        }

        return ['now' => round($now, 2), 'tax' => round($tax, 2), 'later' => array_map(fn (float $one): float => round($one, 2), $later)];
    }

    public static function every(Plan $plan): string
    {
        return trans_choice("bxquotes::t.every_$plan->billing_unit", $plan->billing_period, ['count' => $plan->billing_period]);
    }

    public static function money(float $sum, Quote $quote): string
    {
        return (new Price(['price' => $sum, 'currency' => $quote->currency]))->format($sum);
    }

    /** Everything one says yes to. When a letter of it changes, it is another offer. */
    public static function mark(Quote $quote, ?User $user): string
    {
        return hash('sha256', (string) json_encode([
            $quote->number, $quote->title, $quote->text, $quote->foot, $quote->currency_code, $quote->until?->toDateString(), $quote->pay_days, self::terms($quote)->map(fn (Rule $one): array => $one->only(['months', 'notice', 'after', 'again', 'text']))->values(),
            $quote->lines->map(fn (Line $one): array => [$one->id, $one->product_id, $one->plan_id, $one->name, $one->text, $one->options, $one->quantity, $one->price, $one->setup, $one->optional, self::price($one, $quote, $user)->total]),
        ], JSON_UNESCAPED_UNICODE));
    }

    /** What one is bound to with it, by product. */
    public static function terms(Quote $quote): \Illuminate\Support\Collection
    {
        return $quote->lines->filter->repeats()->mapWithKeys(fn (Line $one): array => [$one->product_id => $quote->rule ?? Contracts::must($one->product_id)])->filter();
    }

    /** Somebody asks. What lies in their cart can come along. */
    public static function ask(User $user, string $text, ?string $company, iterable $cart = [], ?string $currency = null): Quote
    {
        if (! self::$set['ask']) {
            throw new Refused('no_asking');
        }
        if (Quote::where('user_id', $user->id)->where('state', 'asked')->count() >= 3) {
            throw new Refused('asked_enough');
        }
        $quote = DB::transaction(function () use ($user, $text, $company, $cart, $currency): Quote {
            $quote = Quote::create(['token' => Str::random(48), 'user_id' => $user->id, 'company' => $company ?: null, 'currency_code' => $currency ?? config('settings.default_currency'), 'state' => 'asked']);
            $quote->words()->create(['user_id' => $user->id, 'text' => $text]);
            foreach ($cart as $at => $item) {
                self::line($quote, $item, $at);
            }

            return $quote;
        });
        self::team('Somebody asks for a quote', '{{ $who }} asks for a quote.', $quote, $text);

        return $quote;
    }

    private static function line(Quote $quote, CartItem $item, int $at): void
    {
        [$price, $setup] = self::normal($item->product, $item->plan, (array) $item->config_options, $quote->currency_code) ?? [0, 0];
        $quote->lines()->create(['sort' => $at, 'product_id' => $item->product_id, 'plan_id' => $item->plan_id, 'name' => $item->product->name, 'options' => $item->config_options, 'answers' => $item->checkout_config ?: null, 'quantity' => $item->quantity, 'price' => $price, 'setup' => $setup, 'normal' => $price]);
    }

    public static function send(Quote $quote): void
    {
        $quote = DB::transaction(function () use ($quote): Quote {
            $quote = Quote::whereKey($quote->id)->lockForUpdate()->firstOrFail();
            if (! in_array($quote->state, ['asked', 'draft', 'sent', 'declined', 'old'], true)) {
                throw new Refused('not_open');
            }
            if (! $quote->user_id && ! $quote->email) {
                throw new Refused('nobody');
            }
            if ($quote->lines()->doesntExist()) {
                throw new Refused('nothing_in_it');
            }
            if (! $quote->number) {
                $last = Quote::where('number', 'like', self::$set['sign'].now()->year.'-%')->lockForUpdate()->pluck('number')->map(fn (string $one): int => (int) substr(strrchr($one, '-'), 1))->max();
                $quote->number = self::$set['sign'].now()->year.'-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
            if (! $quote->until || $quote->until->isPast()) {
                $quote->until = today()->addDays(self::$set['days']);
            }
            $quote->fill(['state' => 'sent', 'sent_at' => now(), 'seen_at' => null, 'told_at' => null, 'decided_at' => null, 'said' => null])->save();

            return $quote;
        });
        self::tell($quote, 'sent');
    }

    /** To the account, or to the address when there is none yet. */
    public static function tell(Quote $quote, string $what, string $text = ''): void
    {
        $quote->loadMissing('user');
        $with = ['name' => $quote->user?->first_name ?: $quote->who(), 'what' => (string) $quote->number, 'title' => $quote->title ?: (string) $quote->number, 'day' => $quote->until?->format('j F Y') ?? '', 'text' => $text, 'link' => $quote->link()];
        if ($quote->user) {
            NotificationHelper::sendNotification("bxquotes_$what", $with, $quote->user);

            return;
        }
        [$subject, $body, $press] = ['sent' => ['Your quote '.$quote->number, 'we have written a quote for you. It is good until {{ $day }}.', 'Look at the quote'], 'answer' => ['An answer about '.$quote->number, 'we answered you:', 'Open the quote'], 'soon' => ['Your quote ends soon', 'the quote {{ $what }} is good until {{ $day }}.', 'Look at the quote']][$what];
        NotificationHelper::sendSystemEmailNotification($subject, '<p>Hello {{ $name }},</p><p>'.$body.'</p><p style="white-space: pre-line">{{ $text }}</p><p><a href="{{ $link }}">'.$press.'</a></p>', email: $quote->email, data: $with);
    }

    /** What others wrote is only ever data in it, never part of the template. */
    private static function team(string $subject, string $body, Quote $quote, string $text = ''): void
    {
        NotificationHelper::sendSystemEmailNotification($subject, "<p>$body</p>".'<p style="white-space: pre-line">{{ $text }}</p><p><a href="{{ $link }}">Open it</a></p>', data: ['who' => $quote->who(), 'number' => (string) $quote->number, 'text' => $text, 'link' => url('/admin/bloxent-quotes?tab=quotes&one='.$quote->id)]);
    }

    /** Opened by the one it is for. */
    public static function seen(Quote $quote): void
    {
        if ($quote->state === 'sent' && ! $quote->seen_at) {
            Quote::whereKey($quote->id)->whereNull('seen_at')->update(['seen_at' => now()]);
        }
    }

    public static function write(Quote $quote, ?User $user, string $text, bool $team): void
    {
        if ($quote->words()->where('team', false)->where('created_at', '>', now()->subHour())->count() >= 10 && ! $team) {
            throw new Refused('slow');
        }
        $quote->words()->create(['user_id' => $user?->id, 'team' => $team, 'text' => $text]);
        $team ? self::tell($quote, 'answer', $text) : self::team('A question about a quote', '{{ $who }} wrote about the quote {{ $number }}.', $quote, $text);
    }

    /** Whether this person may say yes. */
    public static function fits(Quote $quote, User $user): bool
    {
        return $quote->user_id === null || $quote->user_id === $user->id;
    }

    /**
     * Yes. An order with its services and its bill, at the prices of the quote.
     *
     * @param  list<int>  $chosen  lines that can be left out, and were not
     * @param  array<int, array<string, mixed>>  $answers  what a product asks before it starts, by line
     */
    public static function accept(Quote $quote, User $user, string $name, string $mark, array $chosen, array $answers = [], ?User $team = null): Quote
    {
        $quote = DB::transaction(function () use ($quote, $user, $name, $mark, $chosen, $answers, $team): Quote {
            $quote = Quote::whereKey($quote->id)->lockForUpdate()->with(['lines.product.configOptions', 'lines.plan', 'currency', 'rule'])->firstOrFail();
            if (! $quote->isOpen()) {
                throw new Refused('not_open');
            }
            if (! self::fits($quote, $user)) {
                throw new Refused('not_yours');
            }
            if (! hash_equals(self::mark($quote, $user), $mark)) {
                throw new Refused('changed');
            }
            $lines = $quote->lines->filter(fn (Line $one): bool => ! $one->optional || in_array($one->id, $chosen, true))->values();
            if ($lines->isEmpty()) {
                throw new Refused('nothing_chosen');
            }
            $terms = self::terms($quote);
            $order = $invoice = null;
            if ($lines->contains(fn (Line $one): bool => $one->product_id !== null)) {
                $order = Order::create(['user_id' => $user->id, 'currency_code' => $quote->currency_code]);
            }
            if ($lines->sum(fn (Line $one): float => (float) self::price($one, $quote, $user)->total * $one->quantity) > 0) {
                $invoice = Invoice::create(['user_id' => $user->id, 'due_at' => now()->addDays($quote->pay_days), 'currency_code' => $quote->currency_code, 'status' => Invoice::STATUS_PENDING]);
            }
            foreach ($lines as $line) {
                $price = self::price($line, $quote, $user);
                $service = $line->product_id ? self::service($quote, $line, $order, $user, $price, $answers[$line->id] ?? [], $terms->get($line->product_id)) : null;
                if ((float) $price->total > 0) {
                    $invoice->items()->create(['reference_id' => $service?->id, 'reference_type' => $service ? Service::class : null, 'price' => $price->total, 'quantity' => $line->quantity, 'description' => $service->description ?? Str::limit($line->name, 250)]);
                } elseif ($service) {
                    $service->product->server && CreateJob::dispatch($service)->afterCommit();
                    $service->status = Service::STATUS_ACTIVE;
                    $service->expires_at = $service->calculateNextDueDate();
                    $service->save();
                }
            }
            Line::where('quote_id', $quote->id)->where('optional', true)->update(['taken' => false]);
            Line::whereKey($lines->modelKeys())->update(['taken' => true]);
            $sums = self::sums($quote, $user, $chosen);
            $quote->update(['state' => 'accepted', 'user_id' => $user->id, 'decided_at' => now(), 'order_id' => $order?->id, 'invoice_id' => $invoice?->id, 'signed' => [
                'name' => $name, 'at' => now()->toIso8601String(), 'by' => $team ? 'written down by '.$team->name : 'the customer', 'mark' => $mark, 'now' => $sums['now'], 'tax' => $sums['tax'], 'later' => $sums['later'],
                'lines' => $lines->map(fn (Line $one): array => ['name' => $one->name, 'quantity' => $one->quantity, 'price' => self::price($one, $quote, $user)->price, 'setup' => self::price($one, $quote, $user)->setup_fee])->all(), 'terms' => $terms->map(fn (Rule $one): array => $one->said(false))->values()->all(),
            ]]);
            // Paper of the past needs no passwords.
            Line::where('quote_id', $quote->id)->update(['answers' => null]);

            return $quote;
        });
        $team || self::team('A quote was accepted', '{{ $who }} said yes to the quote {{ $number }}.', $quote);

        return $quote;
    }

    private static function service(Quote $quote, Line $line, Order $order, User $user, Price $price, array $answers, ?Rule $rule): Service
    {
        $product = Product::whereKey($line->product_id)->lockForUpdate()->first();
        if (! $product || ! $line->plan) {
            throw new Refused('gone', ['what' => $line->name]);
        }
        if ($product->stock !== null) {
            if ($product->stock < $line->quantity) {
                throw new Refused('sold_out', ['what' => $line->name]);
            }
            $product->decrement('stock', $line->quantity);
        }
        $service = Contracts::with($rule, fn (): Service => $order->services()->create(['user_id' => $user->id, 'currency_code' => $quote->currency_code, 'product_id' => $product->id, 'plan_id' => $line->plan_id, 'price' => $price->price, 'quantity' => $line->quantity]));
        foreach ($answers + (array) $line->answers as $key => $value) {
            $service->properties()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        foreach ((array) $line->options as $one) {
            $one = (array) $one;
            if (! isset($one['value'])) {
                continue;
            }
            if (in_array($one['option_type'], ['text', 'number'], true)) {
                $service->properties()->updateOrCreate(['key' => $one['option_env_variable'] ?: $one['option_name']], ['name' => $one['option_name'], 'value' => $one['value']]);
            } else {
                $service->configs()->create(['config_option_id' => $one['option_id'], 'config_value_id' => $one['value']]);
            }
        }
        $line->update(['service_id' => $service->id]);

        return $service;
    }

    /** What a product wants to know before it starts, and nobody has said yet. @return array<int, array<int, array<string, mixed>>> */
    public static function asks(Quote $quote): array
    {
        $all = [];
        foreach ($quote->lines as $line) {
            if (! $line->product_id || ! $line->product) {
                continue;
            }
            $has = (array) $line->answers;
            $asks = array_values(array_filter(ExtensionHelper::getCheckoutConfig($line->product, $has), fn (array $one): bool => ! isset($has[$one['name']]) || $has[$one['name']] === ''));
            $asks && $all[$line->id] = $asks;
        }

        return $all;
    }

    public static function decline(Quote $quote, string $why): void
    {
        $many = Quote::whereKey($quote->id)->where('state', 'sent')->update(['state' => 'declined', 'said' => $why ?: null, 'decided_at' => now()]);
        if (! $many) {
            throw new Refused('not_open');
        }
        self::team('A quote was not wanted', '{{ $who }} said no to the quote {{ $number }}.', $quote, $why);
    }

    public static function back(Quote $quote): void
    {
        if (! Quote::whereKey($quote->id)->whereIn('state', ['asked', 'draft', 'sent', 'old'])->update(['state' => 'back', 'decided_at' => now()])) {
            throw new Refused('not_open');
        }
    }

    /** The same once more, for the same person or somebody else. */
    public static function copy(Quote $quote): Quote
    {
        return DB::transaction(function () use ($quote): Quote {
            $new = $quote->replicate(['number', 'token', 'state', 'until', 'sent_at', 'seen_at', 'told_at', 'decided_at', 'said', 'signed', 'order_id', 'invoice_id'])->fill(['token' => Str::random(48), 'state' => 'draft']);
            $new->save();
            $quote->lines()->get()->each(fn (Line $one) => $new->lines()->save($one->replicate(['service_id', 'answers'])->fill(['taken' => true])));

            return $new;
        });
    }

    /** Each morning: what is too late, and what is nearly. */
    public static function daily(): void
    {
        Quote::where('state', 'sent')->where('until', '<', today())->update(['state' => 'old', 'decided_at' => now()]);
        Quote::with('user')->where('state', 'sent')->whereNull('told_at')->where('until', '<=', today()->addDays(3))->where('sent_at', '<', now()->subDays(3))->lazyById(50)->each(function (Quote $one): void {
            $one->update(['told_at' => now()]);
            self::tell($one, 'soon');
        });
    }
}
