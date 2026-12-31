<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Models;

use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Counts the time of one service. */
class Meter extends Model
{
    public const array STATES = ['runs' => 'Runs', 'rests' => 'Rests', 'held' => 'Stopped by the shop', 'empty' => 'No credit', 'done' => 'Over'];

    protected $table = 'ext_bxquotes_meters';

    protected $guarded = ['id'];

    protected $casts = ['month' => 'float', 'hour' => 'float', 'cap' => 'boolean', 'at' => 'datetime', 'told_at' => 'datetime', 'empty_at' => 'datetime'];

    /** What an hour costs right now. */
    public function now(): float
    {
        return match ($this->state) {
            'runs' => $this->hour,
            'rests' => $this->hour * $this->idle / 100,
            default => 0.0,
        };
    }

    public function usage(): HasMany
    {
        return $this->hasMany(Usage::class)->orderBy('month');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rate(): BelongsTo
    {
        return $this->belongsTo(Rate::class);
    }
}
