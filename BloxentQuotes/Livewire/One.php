<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Line;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Quote;
use Paymenter\Extensions\Others\BloxentQuotes\Offers;
use Paymenter\Extensions\Others\BloxentQuotes\Refused;

/** One quote, for the one who has its link. */
class One extends Component
{
    #[Locked]
    public Quote $quote;

    /** What was on the page when it was read. */
    #[Locked]
    public string $mark = '';

    /** @var array<int, bool> */
    public array $with = [];

    /** @var array<int, array<string, mixed>> */
    public array $answers = [];

    public string $name = '';

    public bool $sure = false;

    public string $why = '';

    public string $text = '';

    public function mount(string $token): void
    {
        $this->quote = Quote::where('token', $token)->whereIn('state', ['sent', 'accepted', 'declined', 'old'])->firstOrFail();
        $this->read();
        $this->with = $this->quote->lines->where('optional', true)->mapWithKeys(fn (Line $one): array => [$one->id => $one->taken])->all();
        foreach (Offers::asks($this->quote) as $line => $asks) {
            foreach ($asks as $one) {
                $this->answers[$line][$one['name']] = $one['default'] ?? (in_array($one['type'], ['select', 'radio'], true) ? array_key_first($one['options']) : null);
            }
        }
        $this->name = Auth::user()?->name ?? '';
        if (Auth::user()?->role_id === null) {
            Offers::seen($this->quote);
        }
    }

    private function read(): void
    {
        $this->quote->load('lines.plan', 'lines.product.configOptions', 'lines.product.server', 'currency', 'rule', 'user', 'words.user');
        $this->mark = Offers::mark($this->quote, $this->buyer());
    }

    private function buyer()
    {
        return $this->quote->user ?? Auth::user();
    }

    /** @return list<int> */
    private function chosen(): array
    {
        return array_keys(array_filter($this->with));
    }

    /** Somebody else with the link may read it, and nothing more. */
    private function mine(): bool
    {
        return Auth::check() && Offers::fits($this->quote, Auth::user());
    }

    public function accept()
    {
        if (! Auth::check()) {
            session()->put('url.intended', $this->quote->link());

            return $this->redirect(route('login'));
        }
        if (config('settings.mail_must_verify') && ! Auth::user()->hasVerifiedEmail()) {
            return $this->redirect(route('verification.notice'));
        }
        $rules = ['name' => 'required|string|min:2|max:120', 'sure' => 'accepted'];
        $names = ['name' => __('bxquotes::t.your_name'), 'sure' => __('bxquotes::t.agree')];
        $chosen = $this->chosen();
        foreach (Offers::asks($this->quote) as $line => $asks) {
            $is = $this->quote->lines->firstWhere('id', $line);
            if ($is->optional && ! in_array($line, $chosen, true)) {
                unset($this->answers[$line]);

                continue;
            }
            foreach ($asks as $one) {
                $must = [($one['required'] ?? false) ? 'required' : 'nullable', ...match ($one['type'] ?? 'text') {
                    'select', 'radio' => ['in:'.implode(',', array_keys($one['options']))],
                    'checkbox' => ['boolean'],
                    default => ['string', 'max:1000'],
                }];
                $more = $one['validation'] ?? [];
                $rules["answers.$line.{$one['name']}"] = [...$must, ...(is_array($more) ? $more : explode('|', $more))];
                $names["answers.$line.{$one['name']}"] = $one['label'] ?? $one['name'];
            }
        }
        $this->validate($rules, attributes: $names);
        try {
            // Only what was asked for goes along.
            $answers = collect(Offers::asks($this->quote))->map(fn (array $asks, int $line): array => array_intersect_key($this->answers[$line] ?? [], array_flip(array_column($asks, 'name'))))->all();
            $this->quote = Offers::accept($this->quote, Auth::user(), $this->name, $this->mark, $chosen, $answers);
        } catch (Refused $no) {
            if ($no->why === 'changed') {
                $this->quote->refresh();
                $this->read();
                $this->sure = false;
            }
            throw $no;
        }
        $this->notify(__('bxquotes::t.accepted_done'), 'success', true);

        return $this->redirect($this->quote->invoice_id ? route('invoices.show', $this->quote->invoice_id) : route('bxquotes.mine'), true);
    }

    public function decline(): void
    {
        abort_unless($this->mine(), 403);
        $this->validate(['why' => 'nullable|string|max:1000'], attributes: ['why' => __('bxquotes::t.why')]);
        Offers::decline($this->quote, $this->why);
        $this->quote->refresh();
        $this->read();
    }

    public function write(): void
    {
        abort_unless($this->mine() && in_array($this->quote->fresh()->state, ['sent', 'declined', 'old'], true), 403);
        $this->validate(['text' => 'required|string|min:2|max:4000'], attributes: ['text' => __('bxquotes::t.question')]);
        if (! RateLimiter::attempt('bxquotes-word:'.Auth::id(), 10, fn (): bool => true, 3600)) {
            throw new Refused('slow');
        }
        Offers::write($this->quote, Auth::user(), $this->text, false);
        $this->text = '';
        $this->quote->load('words.user');
    }

    public function render()
    {
        return view('bxquotes::quote', ['open' => $this->quote->isOpen(), 'mine' => $this->mine(), 'buyer' => $this->buyer(), 'sums' => Offers::sums($this->quote, $this->buyer(), $this->quote->isOpen() ? $this->chosen() : null), 'asks' => $this->quote->isOpen() ? Offers::asks($this->quote) : [], 'chosen' => $this->chosen(), 'terms' => Offers::terms($this->quote)])->layoutData(['title' => __('bxquotes::t.quote').' '.$this->quote->number]);
    }
}
