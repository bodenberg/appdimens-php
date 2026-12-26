<?php

/**
 * Adapter for the conformance kit of the AppDimens hub:
 *
 *   python3 <hub>/conformance/run.py -- php conformance/adapter.php
 *
 * It only calls the public API of the library. Every calculation happens there.
 */

declare(strict_types=1);

use AppDimens\AppDimensException;
use AppDimens\Custom\Document;
use AppDimens\Custom\ScalingStrategy;
use AppDimens\Custom\StrategyRegistry;
use AppDimens\DeviceClass;
use AppDimens\Dimens;
use AppDimens\DimenMetrics;
use AppDimens\DpQualifier;
use AppDimens\Inverter;
use AppDimens\Resize;
use AppDimens\Strategy;
use AppDimens\Units;
use AppDimens\UnitType;

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'AppDimens\\')) {
        require __DIR__ . '/../src/' . strtr(substr($class, 10), '\\', '/') . '.php';
    }
});

function screen(stdClass $s): DimenMetrics
{
    return new DimenMetrics(
        $s->width,
        $s->height,
        $s->density,
        $s->fontScale,
        smallestWidth: $s->smallestWidth,
        landscape: $s->landscape,
        multiWindow: $s->multiWindow,
        device: DeviceClass::from($s->device),
    );
}

function constant_of(string $enum, string $name): mixed
{
    return constant($enum . '::' . $name);
}

/** @return array<string, mixed> */
function answer(string $op, stdClass $c): array
{
    static $documents = [];
    switch ($op) {
        case 'factor':
            return ['value' => Strategy::from($c->strategy)->factor(
                screen($c->screen),
                constant_of(DpQualifier::class, $c->qualifier),
                constant_of(Inverter::class, $c->inverter),
                $c->aspectRatio,
                $c->ignoreMultiWindow,
                $c->sensitivity,
            )];
        case 'name':
            return ['value' => (new Dimens(screen($c->screen)))->{$c->name}($c->base)];
        case 'size':
            $name = Strategy::from($c->strategy)->prefix() . 's' . $c->kind . ($c->px ? 'Px' : '');

            return ['value' => (new Dimens(screen($c->screen)))->$name($c->base)];
        case 'space':
            $method = ['SMALL_WIDTH' => 'spaceSw', 'WIDTH' => 'spaceW', 'HEIGHT' => 'spaceH'][$c->axis];

            return ['value' => (new Dimens(screen($c->screen)))->$method($c->percent)];
        case 'unit':
        case 'radius':
            $metrics = new DimenMetrics(density: $c->density, fontScale: $c->fontScale, dpi: $c->ppi);
            $unit = UnitType::from($c->unit);
            if ($op === 'unit') {
                return ['value' => Units::convert($c->value, $unit, UnitType::from($c->to), $metrics)];
            }

            return ['value' => $c->from === 'diameter' ? Units::radius($c->value, $unit, $metrics) : Units::radiusFromCircumference($c->value, $unit, $metrics)];
        case 'resize':
            return ['value' => (new Resize($c->min, $c->max, $c->step))->largest(static fn (float $x): bool => $x <= $c->limit)];
        case 'resizeSteps':
            $steps = (new Resize($c->min, $c->max, $c->step))->steps;

            return ['count' => count($steps), 'first' => $steps[0], 'last' => end($steps)];
        case 'expression':
            try {
                $value = ScalingStrategy::formula($c->formula)->resolve(screen($c->screen))->dp($c->base);
            } catch (AppDimensException) {
                return ['error' => true];
            }

            return is_finite($value) ? ['value' => $value] : ['nonFinite' => true];
        case 'document':
            try {
                (new StrategyRegistry())->load($c->document);

                return ['accepted' => true];
            } catch (AppDimensException) {
                return ['accepted' => false];
            }
        case 'custom':
            $documents[$c->document] ??= Document::parse($c->document)->strategies;
            $resolved = $documents[$c->document][$c->strategy]->resolve(screen($c->screen));

            return ['factor' => $resolved->factor, 'dp' => $resolved->dp($c->base), 'spDp' => $resolved->sp($c->base), 'rules' => $resolved->rules];
        default:
            return ['unsupported' => 'unknown operation ' . $op];
    }
}

ini_set('serialize_precision', '-1');
$requests = fopen($argv[1], 'r');
$answers = fopen($argv[2], 'w');
if ($requests === false || $answers === false) {
    exit(1);
}
while (($line = fgets($requests)) !== false) {
    $request = json_decode($line, flags: JSON_THROW_ON_ERROR);
    fwrite($answers, json_encode(['id' => $request->id] + answer($request->op, $request->in), JSON_THROW_ON_ERROR) . "\n");
}
fclose($answers);
