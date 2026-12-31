<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One month of a meter. */
class Usage extends Model
{
    public $timestamps = false;

    protected $table = 'ext_bxquotes_usage';

    protected $guarded = ['id'];

    protected $casts = ['on' => 'integer', 'off' => 'integer', 'sum' => 'float', 'taken' => 'float'];

    public function meter(): BelongsTo
    {
        return $this->belongsTo(Meter::class);
    }
}
