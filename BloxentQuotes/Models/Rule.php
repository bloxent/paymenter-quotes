<?php

namespace Paymenter\Extensions\Others\BloxentQuotes\Models;

use Illuminate\Database\Eloquent\Model;

/** What is agreed for a time, and how one gets out of it. */
class Rule extends Model
{
    /** What happens after the first time. */
    public const array AFTER = ['open' => 'It goes on, and can be ended at any time with notice', 'again' => 'It begins again for some months', 'end' => 'It ends by itself'];

    protected $table = 'ext_bxquotes_rules';

    protected $guarded = ['id'];

    protected $casts = ['products' => 'array', 'less' => 'float', 'on' => 'boolean'];

    public function covers(int $product): bool
    {
        return ! $this->products || in_array($product, array_map(intval(...), $this->products), true);
    }

    /** One sentence each, for the one who agrees to it. @return list<string> */
    public function said(bool $price = true): array
    {
        return self::words($this, $price);
    }

    /** @return list<string> */
    public static function words(self|Contract $is, bool $price = true): array
    {
        return array_values(array_filter([
            trans_choice('bxquotes::t.for_months', $is->months, ['count' => $is->months]),
            match ($is->after) {
                'end' => __('bxquotes::t.after_end'),
                'again' => trans_choice('bxquotes::t.after_again', $is->again, ['count' => $is->again]).' '.trans_choice('bxquotes::t.notice_before', $is->notice, ['count' => $is->notice]),
                default => $is->notice ? trans_choice('bxquotes::t.after_open', $is->notice, ['count' => $is->notice]) : __('bxquotes::t.after_free'),
            },
            $price && $is->less > 0 ? __('bxquotes::t.less', ['percent' => $is->less + 0]) : null,
        ]));
    }
}
