<?php

declare(strict_types=1);

namespace AppDimens\Css;

use AppDimens\DpQualifier;

/** Sides of the browser window in CSS. @internal */
final class Length
{
    public static function of(DpQualifier $side): string
    {
        return match ($side) {
            DpQualifier::SMALL_WIDTH => 'min(100vw, 100vh)',
            DpQualifier::HEIGHT => '100vh',
            DpQualifier::WIDTH => '100vw',
        };
    }

    /** Media condition for "this side has at least `$min`". */
    public static function atLeast(DpQualifier $side, float $min): string
    {
        $min = Number::text($min);

        return match ($side) {
            DpQualifier::SMALL_WIDTH => "(min-width: {$min}px) and (min-height: {$min}px)",
            DpQualifier::HEIGHT => "(min-height: {$min}px)",
            DpQualifier::WIDTH => "(min-width: {$min}px)",
        };
    }

    /** `offset + slope × length`, in px. */
    public static function line(string $length, float $offset, float $slope): string
    {
        $offset = Number::text(round($offset, 6));
        $slope = Number::text(round($slope, 9));
        if ($slope === '0') {
            return $offset . 'px';
        }

        return $offset === '0' ? "calc($length * $slope)" : "calc({$offset}px + $length * $slope)";
    }

    private function __construct()
    {
    }
}
