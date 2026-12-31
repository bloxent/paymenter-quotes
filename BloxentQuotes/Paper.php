<?php

namespace Paymenter\Extensions\Others\BloxentQuotes;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Paymenter\Extensions\Others\BloxentQuotes\Models\Quote;

/** A quote on paper. */
class Paper
{
    public static function of(Quote $quote)
    {
        $quote->loadMissing('lines.plan', 'lines.product', 'currency', 'user', 'rule');
        $before = app()->getLocale();
        // The letters that come with Paymenter have no Chinese signs.
        str_starts_with($before, 'zh') && app()->setLocale('en');
        try {
            $rtl = in_array(app()->getLocale(), ['ar', 'fa', 'ur'], true);
            $html = view('bxquotes::paper', [
                'quote' => $quote, 'rtl' => $rtl, 'colour' => preg_match('/^#[0-9a-f]{6}$/i', Offers::$set['colour']) ? Offers::$set['colour'] : '#3b3f8f', 'logo' => self::logo(), 'sums' => Offers::sums($quote, $quote->user), 'terms' => Offers::terms($quote),
                't' => fn (?string $text, int $width = 90): string => Script::html($text, $width, $rtl),
            ])->render();
        } finally {
            app()->setLocale($before);
        }

        return Pdf::loadHTML($html, 'UTF-8')->setPaper('a4')->setOption('enable_font_subsetting', true)->setOption('defaultFont', 'DejaVu Sans')->setOption('isRemoteEnabled', false)->setOption('isPhpEnabled', false);
    }

    private static function logo(): ?string
    {
        $path = config('settings.logo');
        if (! is_string($path) || $path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $type = Storage::disk('public')->mimeType($path);

        return in_array($type, ['image/png', 'image/jpeg', 'image/gif'], true) ? "data:$type;base64,".base64_encode(Storage::disk('public')->get($path)) : null;
    }
}
