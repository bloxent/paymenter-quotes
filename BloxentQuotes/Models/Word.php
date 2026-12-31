<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was written about a quote. */
class Word extends Model
{
    protected $table = 'ext_bxquotes_words';

    protected $guarded = ['id'];

    protected $casts = ['team' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}
