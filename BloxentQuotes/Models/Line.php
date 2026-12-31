<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Models;

use App\Models\Plan;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing in a quote: a product of the shop, or work that is paid once. */
class Line extends Model
{
    public $timestamps = false;

    protected $table = 'ext_bxquotes_lines';

    protected $guarded = ['id'];

    // Answers can hold a password for the new server.
    protected $casts = ['options' => 'array', 'answers' => 'encrypted:array', 'optional' => 'boolean', 'taken' => 'boolean', 'price' => 'float', 'setup' => 'float', 'normal' => 'float'];

    protected $hidden = ['answers'];

    /** Comes again with each period. */
    public function repeats(): bool
    {
        return $this->product_id !== null && $this->plan?->type === 'recurring';
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}
