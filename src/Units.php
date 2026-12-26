<?php

declare(strict_types=1);

namespace AppDimens;

/**
 * Physical units: `dp = inches × dpi / density`.
 *
 * `DimenMetrics::$dpi` defaults to 160 × density, as on Android. For CSS or a PDF drawn at 96 units per inch, build the
 * metrics with `dpi: 96 * $density`.
 */
final class Units
{
    /** @return float dp */
    public static function toDp(float $value, UnitType $unit, DimenMetrics $metrics): float
    {
        return match ($unit) {
            UnitType::INCH => $value * $metrics->dpi / $metrics->density,
            UnitType::CM => $value / 2.54 * $metrics->dpi / $metrics->density,
            UnitType::MM => $value / 25.4 * $metrics->dpi / $metrics->density,
            UnitType::SP => $value * $metrics->fontScale,
            UnitType::PX => $value / $metrics->density,
            UnitType::DP => $value,
        };
    }

    /** From one unit to another; `sp` is the size to ask for so that the text has this size after the font scale. */
    public static function convert(float $value, UnitType $from, UnitType $to, DimenMetrics $metrics): float
    {
        return self::toDp($value, $from, $metrics) / self::toDp(1.0, $to, $metrics);
    }

    /** Radius in dp of a circle with this diameter. */
    public static function radius(float $diameter, UnitType $unit, DimenMetrics $metrics): float
    {
        return self::toDp($diameter, $unit, $metrics) / 2.0;
    }

    /** Radius in dp of a circle with this circumference. */
    public static function radiusFromCircumference(float $circumference, UnitType $unit, DimenMetrics $metrics): float
    {
        return self::toDp($circumference, $unit, $metrics) / (2.0 * M_PI);
    }

    private function __construct()
    {
    }
}
