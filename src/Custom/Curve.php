<?php

declare(strict_types=1);

namespace AppDimens\Custom;

use AppDimens\AppDimensException;
use AppDimens\DimenMetrics;

/** How a custom strategy turns `ratio = axis / reference` into a factor. */
final class Curve
{
    /**
     * @param float $parameter exponent, k, t or factor, depending on the type
     * @param non-empty-list<array{float, float}>|null $points `[at, factor]`, sorted
     * @param (\Closure(DimenMetrics): float)|null $code
     */
    private function __construct(
        public readonly CurveType $type,
        public readonly float $parameter = 1.0,
        public readonly ?array $points = null,
        public readonly ?Expression $expression = null,
        public readonly ?\Closure $code = null,
    ) {
    }

    public static function linear(): self
    {
        return new self(CurveType::LINEAR);
    }

    public static function power(float $exponent = 0.75): self
    {
        return new self(CurveType::POWER, self::finite($exponent));
    }

    public static function logarithmic(float $k = 0.4): self
    {
        return new self(CurveType::LOGARITHMIC, self::finite($k));
    }

    public static function interpolated(float $t = 0.5): self
    {
        return new self(CurveType::INTERPOLATED, self::finite($t));
    }

    public static function constant(float $factor = 1.0): self
    {
        return new self(CurveType::CONSTANT, self::finite($factor));
    }

    /** @param array<array{float|int, float|int}> $points `[at, factor]` pairs over the axis in dp, in any order */
    public static function breakpoints(array $points): self
    {
        $sorted = [];
        foreach ($points as [$at, $factor]) {
            if (!is_finite((float) $at) || $at < 0) {
                throw new AppDimensException('a breakpoint needs a finite "at" that is not negative');
            }
            $sorted[] = [(float) $at, self::finite((float) $factor)];
        }
        if ($sorted === []) {
            throw new AppDimensException('breakpoints need at least one point');
        }
        usort($sorted, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return new self(CurveType::BREAKPOINTS, points: $sorted);
    }

    /** A text formula without `base`, `scaled` and `factor`. */
    public static function expression(string $source): self
    {
        return new self(CurveType::EXPRESSION, expression: Expression::parse($source, Expression::CURVE_NAMES));
    }

    /** @param \Closure(DimenMetrics): float $code */
    public static function code(\Closure $code): self
    {
        return new self(CurveType::CODE, code: $code);
    }

    public function factor(float $ratio, float $axis, float $reference, ReferenceScreen $screen, DimenMetrics $metrics): float
    {
        return match ($this->type) {
            CurveType::LINEAR => $ratio,
            CurveType::POWER => $ratio > 0.0 ? $ratio ** $this->parameter : 0.0,
            CurveType::LOGARITHMIC => $ratio > 0.0 ? 1.0 + $this->parameter * log($ratio) : 1.0,
            CurveType::INTERPOLATED => 1.0 + ($ratio - 1.0) * $this->parameter,
            CurveType::CONSTANT => $this->parameter,
            CurveType::BREAKPOINTS => $this->between($axis),
            CurveType::EXPRESSION => $this->expression?->evaluate(Expression::variables($metrics, $ratio, $axis, $reference, $screen)) ?? 1.0,
            CurveType::CODE => $this->code === null ? 1.0 : (float) ($this->code)($metrics),
        };
    }

    private function between(float $axis): float
    {
        $points = $this->points ?? [[0.0, 1.0]];
        [$previousAt, $previousFactor] = $points[0];
        if ($axis <= $previousAt) {
            return $previousFactor;
        }
        foreach ($points as [$at, $factor]) {
            if ($axis <= $at) {
                $span = $at - $previousAt;

                return $span <= 0.0 ? $factor : $previousFactor + ($factor - $previousFactor) * (($axis - $previousAt) / $span);
            }
            [$previousAt, $previousFactor] = [$at, $factor];
        }

        return $previousFactor;
    }

    private static function finite(float $value): float
    {
        return is_finite($value) ? $value : throw new AppDimensException('a curve parameter must be finite');
    }
}
