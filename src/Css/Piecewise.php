<?php

declare(strict_types=1);

namespace AppDimens\Css;

use AppDimens\AppDimensException;

/**
 * Straight lines that follow a factor over one side of the screen, because CSS in today's browsers cannot take the
 * power or logarithm of a length. Each line is within 0.1 % of the real factor. @internal
 */
final class Piecewise
{
    /** Screens covered, in dp. Outside them the first and last lines go on. */
    private const FROM = 100.0;
    private const TO = 7680.0;
    private const STEP = 1.01;
    private const TOLERANCE = 0.0009; // leaves room for what happens between two points
    /** Bend between two points of the grid that asks for one more in the middle. */
    private const BEND = 0.00005;

    /** @param \Closure(float): float $factor */
    private function __construct(private readonly \Closure $factor)
    {
    }

    /**
     * @param \Closure(float): float $factor factor for a length in dp
     * @param list<float> $borders lengths where the factor may jump, besides the ones found here
     *
     * @return non-empty-list<array{from: float, offset: float, slope: float}> `factor = offset + slope × length`
     */
    public static function fit(\Closure $factor, array $borders = []): array
    {
        $checked = static function (float $d) use ($factor): float {
            $value = $factor($d);

            return is_finite($value) ? $value : throw new AppDimensException(sprintf('the factor is not finite on a screen of %s dp', Number::text($d)));
        };

        return (new self($checked))->lines($borders);
    }

    /**
     * @param list<float> $borders
     *
     * @return non-empty-list<array{from: float, offset: float, slope: float}>
     */
    private function lines(array $borders): array
    {
        $grid = [];
        for ($x = self::FROM; $x < self::TO; $x *= self::STEP) {
            $grid[] = round($x);
        }
        $grid[] = self::TO;
        foreach ([...$borders, ...$this->jumps($grid)] as $border) {
            if ($border > self::FROM && $border < self::TO) {
                $cuts[(string) $border] = $border;
            }
        }
        $cuts = array_values($cuts ?? []);
        sort($cuts);

        $lines = [];
        $start = self::FROM;
        foreach ([...$cuts, self::TO] as $end) {
            // Just inside each piece, because the jump may belong to either side of the border.
            $first = $start === self::FROM ? $start : $start + 1e-4;
            $last = $end === self::TO ? $end : $end - 1e-4;
            $points = [[$first, ($this->factor)($first)]];
            foreach ([...array_filter($grid, static fn (float $x): bool => $x > $first && $x < $last), $last] as $x) {
                $this->append($points, [$x, ($this->factor)($x)], 8);
            }
            foreach (self::chords($points) as $i => $line) {
                $lines[] = $i === 0 ? ['from' => $start] + $line : $line;
            }
            $start = $end;
        }

        return self::merge($lines) ?: [['from' => 0.0, 'offset' => 1.0, 'slope' => 0.0]];
    }

    /**
     * Adds a point, and others before it where the curve bends, such as the limit of a clamp.
     *
     * @param non-empty-list<array{float, float}> $points
     * @param array{float, float} $point
     */
    private function append(array &$points, array $point, int $depth): void
    {
        [$x0, $y0] = $points[count($points) - 1];
        $middle = ($x0 + $point[0]) / 2.0;
        $value = ($this->factor)($middle);
        if ($depth > 0 && abs($value - ($y0 + $point[1]) / 2.0) > self::BEND * abs($value) + 1e-9) {
            $this->append($points, [$middle, $value], $depth - 1);
            $this->append($points, $point, $depth - 1);
        } else {
            $points[] = $point;
        }
    }

    /**
     * Longest lines between points of the curve that stay within the tolerance.
     *
     * @param list<array{float, float}> $points
     *
     * @return list<array{from: float, offset: float, slope: float}>
     */
    private static function chords(array $points): array
    {
        $lines = [];
        $last = count($points) - 1;
        for ($i = 0; $i < $last; $i = $best) {
            [$x0, $y0] = $points[$i];
            $low = $best = $i + 1;
            $high = $last;
            while ($low <= $high) {
                $j = $high === $last && $low === $i + 1 ? $last : ($low + $high) >> 1; // the whole range first
                $slope = ($points[$j][1] - $y0) / ($points[$j][0] - $x0);
                $fits = true;
                for ($n = $i + 1; $n < $j && $fits; $n++) {
                    $fits = abs($y0 + $slope * ($points[$n][0] - $x0) - $points[$n][1]) <= self::TOLERANCE * abs($points[$n][1]) + 1e-9;
                }
                if ($fits) {
                    $best = $j;
                    $low = $j + 1;
                } else {
                    $high = $j - 1;
                }
            }
            $slope = ($points[$best][1] - $y0) / ($points[$best][0] - $x0);
            $lines[] = ['from' => $x0, 'offset' => $y0 - $slope * $x0, 'slope' => $slope];
        }

        return $lines;
    }

    /**
     * Neighbours that are the same line become one.
     *
     * @param list<array{from: float, offset: float, slope: float}> $lines
     *
     * @return list<array{from: float, offset: float, slope: float}>
     */
    private static function merge(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $previous = end($out);
            if ($previous === false || abs($previous['slope'] - $line['slope']) > 1e-8 || abs($previous['offset'] - $line['offset']) > 1e-5) {
                $out[] = $line;
            }
        }

        return $out;
    }

    /**
     * Places where a rule or a formula such as `sw >= 600 ? 1.2 : 1` makes the factor jump.
     *
     * @param list<float> $grid
     *
     * @return list<float>
     */
    private function jumps(array $grid): array
    {
        $values = array_map($this->factor, $grid);
        $jumps = [];
        for ($i = 1, $n = count($grid); $i < $n; $i++) {
            $here = abs($values[$i] - $values[$i - 1]);
            $before = $i > 1 ? abs($values[$i - 1] - $values[$i - 2]) : 0.0;
            $after = $i < $n - 1 ? abs($values[$i + 1] - $values[$i]) : 0.0;
            if ($here <= self::TOLERANCE * abs($values[$i]) + 2.0 * min($before, $after)) {
                continue;
            }
            [$low, $high, $left, $right] = [$grid[$i - 1], $grid[$i], $values[$i - 1], $values[$i]];
            while ($high - $low > 1e-4) {
                $middle = ($low + $high) / 2.0;
                $value = ($this->factor)($middle);
                if (abs($value - $left) <= abs($right - $value)) {
                    [$low, $left] = [$middle, $value];
                } else {
                    [$high, $right] = [$middle, $value];
                }
            }
            if (abs($right - $left) > self::TOLERANCE * abs($right)) {
                $jumps[] = round($high, 3);
            }
        }

        return $jumps;
    }
}
