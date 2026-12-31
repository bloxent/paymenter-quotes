<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Models;

use App\Models\Currency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An offer in writing for one person. */
class Quote extends Model
{
    public const array STATES = ['asked' => 'Asked for', 'draft' => 'Being written', 'sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Not wanted', 'old' => 'Too late', 'back' => 'Taken back'];

    protected $table = 'ext_bxquotes_quotes';

    protected $guarded = ['id'];

    protected $casts = ['until' => 'date', 'sent_at' => 'datetime', 'seen_at' => 'datetime', 'told_at' => 'datetime', 'decided_at' => 'datetime', 'signed' => 'array'];

    protected $hidden = ['token', 'note'];

    public function isOpen(): bool
    {
        return $this->state === 'sent' && (! $this->until || $this->until->endOfDay()->isFuture());
    }

    public function link(): string
    {
        return route('bxquotes.quote', $this->token);
    }

    public function who(): string
    {
        return $this->user?->name ?: ($this->name ?: (string) $this->email);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(Line::class)->orderBy('sort')->orderBy('id');
    }

    public function words(): HasMany
    {
        return $this->hasMany(Word::class)->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(Rule::class);
    }
}
