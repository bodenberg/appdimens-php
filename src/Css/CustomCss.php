<?php

declare(strict_types=1);

namespace AppDimens\Css;

use AppDimens\AppDimensException;
use AppDimens\Custom\Axis;
use AppDimens\Custom\Config;
use AppDimens\Custom\Curve;
use AppDimens\Custom\CurveType;
use AppDimens\Custom\Expression;
use AppDimens\Custom\Rule;
use AppDimens\Custom\ScalingStrategy;
use AppDimens\DeviceClass;
use AppDimens\DimenMetrics;
use AppDimens\DpQualifier;

/**
 * Writes the factor of a custom strategy as CSS that follows the window without JavaScript. @internal
 *
 * Exact for linear, interpolated and constant curves without rules; within 0.1 % for the rest. It assumes what CSS
 * cannot know: font scale 1, no multi-window, and a device that is a phone or, from 600 dp, a tablet.
 */
final class CustomCss
{
    /** Largest aspect-ratio sensitivity that may be left out: under 1.5 % even on very long screens. */
    private const NEGLIGIBLE_SENSITIVITY = 0.01;

    /**
     * @return list<array{media: string, value: string}> later entries win
     *
     * @throws AppDimensException when CSS alone cannot express the strategy
     */
    public static function values(ScalingStrategy $strategy): array
    {
        // Rules for a TV, a watch… or for multi-window can never match in plain CSS.
        $config = $strategy->config;
        $config = $config->with(['rules' => array_values(array_filter($config->rules, static fn (Rule $rule): bool => $rule->when->multiWindow !== true
            && ($rule->when->devices === null || array_intersect(['phone', 'tablet'], array_column($rule->when->devices, 'value')) !== [])))]);
        if ($strategy->dependsOnValue) {
            throw self::impossible($strategy, 'its result is not "value × factor" (it has valueClamp or a formula that is not base × something)');
        }
        $exact = self::exact($config);
        if ($exact !== null) {
            return [['media' => '', 'value' => $exact]];
        }

        // What the factor reads: s, w and h are sides; "long" is the longer one; "ratio" needs both sides.
        $reads = self::reads([$config, ...array_map(static fn (Rule $rule): Config => $config->with($rule->set), $config->rules)], $strategy);
        $borders = [];
        foreach ($config->rules as $rule) {
            foreach ($rule->when->ranges as $name => $range) {
                $reads[['smallestWidth' => 's', 'width' => 'w', 'height' => 'h', 'aspectRatio' => 'ratio'][$name]] = true;
                $borders = [...$borders, ...array_filter($range, static fn (?float $x): bool => $x !== null)];
            }
            if ($rule->when->devices !== null) {
                $reads['s'] = $reads['device'] = true;
            }
            if ($rule->when->landscape !== null) {
                $reads['orientation'] = true;
            }
        }
        $tablet = isset($reads['device']) ? DeviceClass::TABLET_MIN_SMALLEST_WIDTH : null;
        unset($reads['device']);
        if (isset($reads['ratio'])) {
            throw self::impossible($strategy, 'it depends on width and height at the same time');
        }

        foreach (['s' => DpQualifier::SMALL_WIDTH, 'w' => DpQualifier::WIDTH, 'h' => DpQualifier::HEIGHT] as $side => $axis) {
            if (array_diff_key($reads, [$side => true]) === []) {
                return self::lines($strategy, $axis, $side === 'h', '', $borders, $tablet);
            }
        }
        // In one orientation the smallest width is one of the sides, so two sides may turn into one.
        $values = [];
        foreach (['portrait' => ['s' => 'w', 'long' => 'h'], 'landscape' => ['s' => 'h', 'long' => 'w']] as $orientation => $same) {
            $sides = [];
            foreach (array_keys(array_diff_key($reads, ['orientation' => true])) as $side) {
                $sides[$same[$side] ?? $side] = true;
            }
            if (count($sides) > 1) {
                throw self::impossible($strategy, 'it depends on width and height at the same time');
            }
            $axis = isset($sides['h']) ? DpQualifier::HEIGHT : DpQualifier::WIDTH;
            $values = [...$values, ...self::lines($strategy, $axis, $orientation === 'landscape', "(orientation: $orientation)", $borders, $tablet)];
        }

        return $values;
    }

    /** `clamp(min, a + b × length, max)`, when the strategy is that simple. */
    private static function exact(Config $c): ?string
    {
        $curve = $c->curve ?? Curve::linear();
        if ($c->rules !== [] || $c->formula !== null || self::hasRatio($c)) {
            return null;
        }
        $slope = match ($curve->type) {
            CurveType::LINEAR => 1.0,
            CurveType::INTERPOLATED => $curve->parameter,
            CurveType::CONSTANT => 0.0,
            default => null,
        };
        if ($slope === null) {
            return null;
        }
        $length = match ($c->axis) {
            Axis::SMALLEST_WIDTH, Axis::MIN => 'min(100vw, 100vh)',
            Axis::WIDTH => '100vw',
            Axis::HEIGHT => '100vh',
            Axis::MAX => 'max(100vw, 100vh)',
            Axis::PERIMETER => '(100vw + 100vh)',
            Axis::DIAGONAL => 'hypot(100vw, 100vh)',
        };
        $offset = $curve->type === CurveType::CONSTANT ? $curve->parameter : 1.0 - $slope;
        $slope *= $c->multiplier / $c->reference->read($c->axis);
        $value = Length::line($length, $offset * $c->multiplier, $slope);
        if ($c->minFactor !== null) {
            $value = 'max(' . Number::text($c->minFactor) . 'px, ' . $value . ')';
        }

        return $c->maxFactor === null ? $value : 'min(' . Number::text($c->maxFactor) . 'px, ' . $value . ')';
    }

    /**
     * Rules can combine, so an axis set by one and a curve set by another count together.
     *
     * @param list<Config> $configs
     *
     * @return array<string, true>
     */
    private static function reads(array $configs, ScalingStrategy $strategy): array
    {
        $names = [];
        $axes = [];
        $usesAxis = false;
        $ratio = false;
        $sensitivity = 0.0;
        foreach ($configs as $c) {
            $curve = $c->curve ?? Curve::linear();
            if ($curve->type === CurveType::CODE) {
                throw self::impossible($strategy, 'its factor is PHP code');
            }
            $axes[$c->axis->value] = $c->axis;
            $usesAxis = $usesAxis || !in_array($curve->type, [CurveType::CONSTANT, CurveType::EXPRESSION], true);
            $ratio = $ratio || $c->aspectRatio;
            $sensitivity = max($sensitivity, abs($c->sensitivity ?? 0.0));
            foreach ([$curve->expression, $c->formula] as $expression) {
                $names = [...$names, ...($expression instanceof Expression ? $expression->names() : [])];
            }
        }
        if ($ratio && $sensitivity > self::NEGLIGIBLE_SENSITIVITY) {
            throw self::impossible($strategy, 'its aspect-ratio sensitivity is above ' . self::NEGLIGIBLE_SENSITIVITY);
        }
        $reads = [];
        if ($usesAxis || array_intersect($names, ['ratio', 'axis', 'ref']) !== []) {
            foreach ($axes as $axis) {
                $reads[match ($axis) {
                    Axis::SMALLEST_WIDTH, Axis::MIN => 's',
                    Axis::WIDTH => 'w',
                    Axis::HEIGHT => 'h',
                    Axis::MAX => 'long',
                    Axis::DIAGONAL, Axis::PERIMETER => 'ratio',
                }] = true;
            }
        }
        foreach ($names as $name) {
            $read = match ($name) {
                'sw', 'shortSide' => 's',
                'phone', 'tablet' => 'device',
                'width' => 'w',
                'height' => 'h',
                'longSide' => 'long',
                'diagonal', 'perimeter', 'aspectRatio' => 'ratio',
                'landscape', 'portrait' => 'orientation',
                'density' => throw self::impossible($strategy, 'it reads the pixel density'),
                default => null,
            };
            if ($read !== null) {
                $reads[$read] = true;
            }
        }
        if (isset($reads['device'])) {
            $reads['s'] = true;
        }

        return $reads;
    }

    private static function hasRatio(Config $c): bool
    {
        return $c->aspectRatio && abs($c->sensitivity ?? 0.0) > self::NEGLIGIBLE_SENSITIVITY;
    }

    /**
     * @param list<float> $borders
     *
     * @return list<array{media: string, value: string}>
     */
    private static function lines(ScalingStrategy $strategy, DpQualifier $axis, bool $landscape, string $media, array $borders, ?float $tablet): array
    {
        // Long side = 1.78 × short side, so that the aspect ratio plays no part.
        $ratio = DimenMetrics::REFERENCE_ASPECT_RATIO;
        $long = ($axis === DpQualifier::HEIGHT) !== $landscape;
        $screen = static function (float $d) use ($landscape, $long, $ratio): DimenMetrics {
            [$short, $other] = $long ? [$d / $ratio, $d] : [$d, $d * $ratio];

            return $landscape ? new DimenMetrics($other, $short) : new DimenMetrics($short, $other);
        };
        $values = [];
        if ($tablet !== null) { // the border is on the short side
            $borders[] = $long ? $tablet * $ratio : $tablet;
        }
        foreach (Piecewise::fit(static fn (float $d): float => $strategy->resolve($screen($d))->dp(1.0), $borders) as $i => $line) {
            $conditions = array_filter([$media, $i === 0 ? '' : Length::atLeast($axis, $line['from'])]);
            $values[] = ['media' => implode(' and ', $conditions), 'value' => Length::line(Length::of($axis), $line['offset'], $line['slope'])];
        }

        return $values;
    }

    private static function impossible(ScalingStrategy $strategy, string $reason): AppDimensException
    {
        return new AppDimensException(sprintf(
            'the custom strategy "%s" cannot become CSS without JavaScript: %s. Use it with known measures (Dimens::cdp), or load the Web library on the page',
            $strategy->id,
            $reason,
        ));
    }

    private function __construct()
    {
    }
}
