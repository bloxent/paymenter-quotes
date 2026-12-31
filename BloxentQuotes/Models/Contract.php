<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Models;

use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one service is bound to. */
class Contract extends Model
{
    protected $table = 'ext_bxquotes_contracts';

    protected $guarded = ['id'];

    protected $casts = ['less' => 'float', 'before' => 'float', 'starts_at' => 'date', 'ends_at' => 'date', 'leave_at' => 'date', 'said_at' => 'datetime', 'told_at' => 'datetime'];

    /** Its first time, or the one it began again with, is not over. */
    public function binds(): bool
    {
        return $this->ends_at !== null && $this->ends_at->gt(today());
    }

    /** @return list<string> */
    public function said(): array
    {
        return Rule::words($this);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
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
