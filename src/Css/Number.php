<?php

declare(strict_types=1);

namespace AppDimens\Css;

use AppDimens\AppDimensException;

/** Numbers in CSS: always a dot, never a locale or `precision` setting of php.ini. */
final class Number
{
    /** Rounded to four decimals, as the Web library writes its variables: `21.92px`. */
    public static function px(float $value): string
    {
        return self::text(floor($value * 1e4 + 0.5) / 1e4) . 'px';
    }

    /** Shortest text that reads back as the same number, without an exponent. */
    public static function text(float $value): string
    {
        if (!is_finite($value)) {
            throw new AppDimensException('a CSS size must be finite');
        }
        if ($value === 0.0) {
            return '0';
        }
        foreach ([15, 16, 17] as $digits) {
            $text = sprintf('%.' . $digits . 'h', $value);
            if ((float) $text === $value) {
                break;
            }
        }
        if (str_contains($text, 'e')) { // 1.0e-5: valid in CSS, but the Web library writes 0.00001
            $text = rtrim(rtrim(sprintf('%.20F', $value), '0'), '.');
        }

        return $text;
    }

    private function __construct()
    {
    }
}
