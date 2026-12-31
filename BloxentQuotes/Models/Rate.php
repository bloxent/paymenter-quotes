<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Models;

use App\Models\Plan;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A product that can be paid by the hour, from the credit. */
class Rate extends Model
{
    /** Hours in a month, as everybody counts them. */
    public const int HOURS = 730;

    protected $table = 'ext_bxquotes_rates';

    protected $guarded = ['id'];

    protected $casts = ['more' => 'float', 'cap' => 'boolean', 'on' => 'boolean'];

    public function hour(float $month): float
    {
        return round($month / self::HOURS * (1 + $this->more / 100), 6);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
