<?php

namespace Paymenter\Extensions\Others\BloxentQuotes;

/**
 * The PDF writer of Paymenter puts letter after letter from the left. Arabic would stand there backwards and unjoined.
 * So the letters are joined and put in the order of the eye here, line by line, before it gets them.
 */
class Script
{
    /** Letter => its first form in the block of finished forms, and whether it joins to the next one. */
    private const array FORMS = [
        'ء' => [0xFE80, 0], 'آ' => [0xFE81, 1], 'أ' => [0xFE83, 1], 'ؤ' => [0xFE85, 1], 'إ' => [0xFE87, 1], 'ئ' => [0xFE89, 2], 'ا' => [0xFE8D, 1], 'ب' => [0xFE8F, 2], 'ة' => [0xFE93, 1], 'ت' => [0xFE95, 2], 'ث' => [0xFE99, 2],
        'ج' => [0xFE9D, 2], 'ح' => [0xFEA1, 2], 'خ' => [0xFEA5, 2], 'د' => [0xFEA9, 1], 'ذ' => [0xFEAB, 1], 'ر' => [0xFEAD, 1], 'ز' => [0xFEAF, 1], 'س' => [0xFEB1, 2], 'ش' => [0xFEB5, 2], 'ص' => [0xFEB9, 2], 'ض' => [0xFEBD, 2],
        'ط' => [0xFEC1, 2], 'ظ' => [0xFEC5, 2], 'ع' => [0xFEC9, 2], 'غ' => [0xFECD, 2], 'ف' => [0xFED1, 2], 'ق' => [0xFED5, 2], 'ك' => [0xFED9, 2], 'ل' => [0xFEDD, 2], 'م' => [0xFEE1, 2], 'ن' => [0xFEE5, 2], 'ه' => [0xFEE9, 2],
        'و' => [0xFEED, 1], 'ى' => [0xFEEF, 1], 'ي' => [0xFEF1, 2], 'پ' => [0xFB56, 2], 'چ' => [0xFB7A, 2], 'ژ' => [0xFB8A, 1], 'گ' => [0xFB92, 2], 'ک' => [0xFB8E, 2], 'ی' => [0xFBFC, 2], 'ـ' => [0x0640, 3],
    ];

    /** Lam with an alef is one sign. */
    private const array LAM = ['آ' => 0xFEF5, 'أ' => 0xFEF7, 'إ' => 0xFEF9, 'ا' => 0xFEFB];

    private const array TURNED = ['(' => ')', ')' => '(', '[' => ']', ']' => '[', '{' => '}', '}' => '{', '<' => '>', '>' => '<', '«' => '»', '»' => '«'];

    public static function has(string $text): bool
    {
        return preg_match('/[\x{0590}-\x{08FF}]/u', $text) === 1;
    }

    /** Ready for the page, with line ends after about so many letters. Text without Arabic letters in a left-to-right page stays as it is. */
    public static function html(?string $text, int $width = 90, bool $rtl = false): string
    {
        $text = trim((string) $text);
        if (! self::has($text) && ! $rtl) {
            return nl2br(e($text), false);
        }
        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            foreach (self::wrap($line, $width) as $part) {
                $out[] = e(self::has($part) ? self::line($part, true) : $part);
            }
        }

        return implode('<br>', $out);
    }

    /** @return list<string> */
    private static function wrap(string $line, int $width): array
    {
        $out = [];
        $now = '';
        foreach (preg_split('/\s+/u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if ($now !== '' && mb_strlen("$now $word") > $width) {
                $out[] = $now;
                $now = $word;
            } else {
                $now = $now === '' ? $word : "$now $word";
            }
        }

        return [...$out, $now];
    }

    /** One line in the order of the eye. */
    public static function line(string $text, bool $rtl): string
    {
        $signs = mb_str_split(self::join($text));
        $kinds = array_map(fn (string $one): string => match (true) {
            preg_match('/[\x{0590}-\x{065F}\x{066E}-\x{06EF}\x{06FA}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFC}]/u', $one) === 1 => 'R',
            preg_match('/[\p{L}\p{N}]/u', $one) === 1 => 'L',
            default => '?',
        }, $signs);
        // Signs between two of a kind belong to them (12.50, a@b.c), others to the line. What money and numbers carry goes with the number.
        $count = count($signs);
        $base = $rtl ? 'R' : 'L';
        for ($i = 0; $i < $count; $i++) {
            if ($kinds[$i] !== '?') {
                continue;
            }
            for ($end = $i; $end < $count && $kinds[$end] === '?'; $end++);
            $left = $i > 0 ? $kinds[$i - 1] : $base;
            $right = $end < $count ? $kinds[$end] : $base;
            for ($k = $i; $k < $end; $k++) {
                $near = ($k === $end - 1 && $right === 'L' && preg_match('/[\p{Sc}#+\-]/u', $signs[$k])) || ($k === $i && $left === 'L' && preg_match('/[\p{Sc}%]/u', $signs[$k]));
                $kinds[$k] = $near ? 'L' : ($left === $right ? $left : $base);
            }
            $i = $end - 1;
        }
        $runs = [];
        foreach ($signs as $i => $one) {
            $last = count($runs) - 1;
            if ($last >= 0 && $runs[$last][0] === $kinds[$i]) {
                $runs[$last][1][] = $one;
            } else {
                $runs[] = [$kinds[$i], [$one]];
            }
        }
        $runs = array_map(fn (array $run): string => $run[0] === 'R' ? strtr(implode('', array_reverse($run[1])), self::TURNED) : implode('', $run[1]), $runs);

        return implode('', $rtl ? array_reverse($runs) : $runs);
    }

    /** Joined letters. The small marks above and below are left out: they would stand beside their letter. */
    private static function join(string $text): string
    {
        $signs = mb_str_split((string) preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $text));
        $out = '';
        $before = false; // whether the letter before reaches out to this one
        for ($i = 0, $count = count($signs); $i < $count; $i++) {
            $one = $signs[$i];
            if (! isset(self::FORMS[$one])) {
                $out .= $one;
                $before = false;

                continue;
            }
            if ($one === 'ل' && isset(self::LAM[$signs[$i + 1] ?? ''])) {
                $out .= mb_chr(self::LAM[$signs[++$i]] + ($before ? 1 : 0));
                $before = false;

                continue;
            }
            [$code, $kind] = self::FORMS[$one];
            $next = isset(self::FORMS[$signs[$i + 1] ?? '']) && self::FORMS[$signs[$i + 1]][1] > 0;
            // Apart, at the end, at the beginning, in the middle.
            $out .= mb_chr(match (true) {
                $kind === 3, $kind === 0 => $code,
                $kind === 1 => $code + ($before ? 1 : 0),
                default => $code + ($before ? ($next ? 3 : 1) : ($next ? 2 : 0)),
            });
            $before = $kind >= 2 && $next;
        }

        return $out;
    }
}
