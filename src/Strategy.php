<?php

declare(strict_types=1);

namespace AppDimens;

/**
 * The 12 built-in strategies. Each one gives a factor that depends on the screen and never on the value, so
 * `result = value × factor`. The formulas are those of the AppDimens conformance specification, section 3.
 */
enum Strategy: string
{
    case SCALED = 'scaled';
    case PERCENT = 'percent';
    case POWER = 'power';
    case FLUID = 'fluid';
    case AUTO = 'auto';
    case DIAGONAL = 'diagonal';
    case FILL = 'fill';
    case FIT = 'fit';
    case INTERPOLATED = 'interpolated';
    case LOGARITHMIC = 'logarithmic';
    case PERIMETER = 'perimeter';
    case DENSITY = 'density';

    public const SENSITIVITY_DEFAULT = 0.08 / 30.0;
    private const ADJUSTMENT = 0.10 / 30.0;

    /** Prefix in the short names: `''` → `sdp`, `'pw'` → `pwsdp`. */
    public function prefix(): string
    {
        return match ($this) {
            self::SCALED => '',
            self::PERCENT => 'p',
            self::POWER => 'pw',
            self::FLUID => 'f',
            self::AUTO => 'a',
            self::DIAGONAL => 'dg',
            self::FILL => 'fl',
            self::FIT => 'ft',
            self::INTERPOLATED => 'i',
            self::LOGARITHMIC => 'log',
            self::PERIMETER => 'pr',
            self::DENSITY => 'd',
        };
    }

    public static function fromPrefix(string $prefix): ?self
    {
        foreach (self::cases() as $strategy) {
            if ($strategy->prefix() === $prefix) {
                return $strategy;
            }
        }

        return null;
    }

    /** Diagonal, perimeter, fit, fill and density read the whole screen, so axis and inverter do not matter. */
    public function ignoresAxis(): bool
    {
        return match ($this) {
            self::DIAGONAL, self::PERIMETER, self::FIT, self::FILL, self::DENSITY => true,
            default => false,
        };
    }

    /**
     * Factor for any combination of options.
     *
     * @param float|null $sensitivity aspect-ratio sensitivity; null uses the default (0.08 / 30)
     */
    public function factor(
        DimenMetrics $metrics,
        DpQualifier $qualifier = DpQualifier::SMALL_WIDTH,
        Inverter $inverter = Inverter::DEFAULT,
        bool $aspectRatio = false,
        bool $ignoreMultiWindow = false,
        ?float $sensitivity = null,
    ): float {
        if ($sensitivity !== null && !is_finite($sensitivity)) {
            throw new AppDimensException('The aspect-ratio sensitivity must be finite.');
        }
        if ($ignoreMultiWindow && $metrics->multiWindow) {
            return 1.0;
        }
        $d = $metrics->axis($inverter->apply($qualifier, $metrics->landscape));
        $k = $sensitivity ?? self::SENSITIVITY_DEFAULT;
        if ($aspectRatio && ($this === self::SCALED || $this === self::PERCENT)) {
            return 1.0 + ($d - DimenMetrics::BASE_WIDTH) * (self::ADJUSTMENT + $k * $metrics->logAspectRatio);
        }
        $factor = $this->curve($d, $metrics);

        return $aspectRatio ? $factor * (1.0 + $k * $metrics->logAspectRatio) : $factor;
    }

    private function curve(float $d, DimenMetrics $m): float
    {
        return match ($this) {
            self::SCALED, self::PERCENT => $d / 300.0,
            self::POWER => ($d / 300.0) ** 0.75,
            self::FLUID => $d <= 320.0 ? 0.8 : ($d >= 768.0 ? 1.2 : 0.8 + 0.4 * ($d - 320.0) / 448.0),
            self::AUTO => $d <= 480.0 ? $d / 300.0 : 1.6 + 0.4 * log(1.0 + ($d - 480.0) / 300.0),
            self::INTERPOLATED => 1.0 + ($d / 300.0 - 1.0) * 0.5,
            // A zero axis has no logarithm; 1 is what the Web and Python libraries give there.
            self::LOGARITHMIC => $d > 0.0 ? 1.0 + 0.4 * log($d / 300.0) : 1.0,
            self::DIAGONAL => sqrt($m->shortSide ** 2 + $m->longSide ** 2) / 611.6305,
            self::PERIMETER => ($m->shortSide + $m->longSide) / 833.0,
            self::FIT => min($m->shortSide / 300.0, $m->longSide / 533.0),
            self::FILL => max($m->shortSide / 300.0, $m->longSide / 533.0),
            self::DENSITY => $m->density,
        };
    }
}
