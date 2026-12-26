<?php

declare(strict_types=1);

namespace AppDimens;

/** Largest size of a range that fits, with few measurements (binary search). */
final class Resize
{
    public const MAX_STEPS = 4096;

    /** @var non-empty-list<float> candidates, smallest first */
    public readonly array $steps;

    /** `min, min + step, …, max`. A reversed range is swapped; a step ≤ 0 leaves only `min`. */
    public function __construct(float $min, float $max, float $step = 1.0)
    {
        if (!is_finite($min) || !is_finite($max) || is_nan($step)) {
            throw new AppDimensException('The range and the step must be finite.');
        }
        if ($min > $max) {
            [$min, $max] = [$max, $min];
        }
        $steps = [$min];
        if ($step > 0.0) {
            $whole = floor(($max - $min) / $step + 1e-4);
            $last = (int) min($whole, self::MAX_STEPS - 1);
            for ($i = 1; $i <= $last; $i++) {
                $steps[] = min($min + $i * $step, $max);
            }
            if (count($steps) < self::MAX_STEPS && end($steps) < $max - $step * 1e-4) {
                $steps[] = $max;
            }
        }
        $this->steps = $steps;
    }

    /**
     * Largest candidate accepted by `$fits`, or 0 when none is. Once a size does not fit, no larger one may fit.
     *
     * @param callable(float): bool $fits
     */
    public function largest(callable $fits): float
    {
        $best = 0.0;
        $low = 0;
        $high = count($this->steps) - 1;
        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            if ($fits($this->steps[$middle])) {
                $best = $this->steps[$middle];
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        return $best;
    }

    /**
     * Largest font size whose text fits a box, or `$min` when nothing fits. `$measure` returns `[width, height]`,
     * for example from GD's `imagettfbbox()` or from a PDF library.
     *
     * @param callable(string, float): array{float|int, float|int} $measure
     */
    public static function text(string $text, float $maxWidth, float $maxHeight, callable $measure, float $min = 8.0, float $max = 96.0, float $step = 0.5): float
    {
        $range = new self($min, $max, $step);
        $size = $range->largest(static function (float $size) use ($text, $measure, $maxWidth, $maxHeight): bool {
            [$width, $height] = $measure($text, $size);

            return $width <= $maxWidth && $height <= $maxHeight;
        });

        return $size > 0.0 ? $size : $range->steps[0];
    }
}
