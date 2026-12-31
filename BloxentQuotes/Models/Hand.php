<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Models;

use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A service on its way to another person. */
class Hand extends Model
{
    public const array STATES = ['open' => 'Waits', 'done' => 'Taken', 'back' => 'Taken back', 'no' => 'Not wanted', 'old' => 'Too late'];

    protected $table = 'ext_bxquotes_hands';

    protected $guarded = ['id'];

    protected $casts = ['team' => 'boolean', 'dies_at' => 'datetime'];

    protected $hidden = ['token'];

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_id');
    }
}
