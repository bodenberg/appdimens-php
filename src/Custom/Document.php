<?php

declare(strict_types=1);

namespace AppDimens\Custom;

use AppDimens\AppDimensException;
use AppDimens\DeviceClass;

/**
 * Reads and writes the JSON of custom strategies, shared by every AppDimens library (conformance specification,
 * section 9.1). A document is accepted or rejected as a whole, and the error says where the problem is.
 */
final class Document
{
    public const VERSION = 1;

    /** Objects of the document. Only used to tell an empty PHP array apart: `[]` is an object there. */
    private const OBJECTS = ['reference', 'clamp', 'valueClamp', 'aspectRatio', 'fontScale', 'when', 'set', 'curve', 'smallestWidth', 'width', 'height'];

    /** @param array<string, ScalingStrategy> $strategies by id */
    private function __construct(public readonly array $strategies, public readonly ?string $default)
    {
    }

    /**
     * @param string|array<mixed> $document JSON text, or the same structure as a PHP array
     * @param (callable(string): ?ScalingStrategy)|null $lookup finds parents that are not in the document; built-ins and presets when null
     */
    public static function parse(string|array $document, ?callable $lookup = null): self
    {
        $lookup ??= BuiltIn::find(...);
        if (is_string($document)) {
            try {
                $root = json_decode($document, false, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new AppDimensException('invalid JSON: ' . $e->getMessage(), 0, $e);
            }
        } else {
            $root = self::fromArray($document);
        }
        $default = null;
        if ($root instanceof \stdClass && property_exists($root, 'strategies')) {
            $version = $root->version ?? null;
            if ((is_int($version) || is_float($version)) && (int) $version > self::VERSION) {
                throw new AppDimensException(sprintf('version %s of the strategies format is not supported', $version));
            }
            $items = self::list($root->strategies, 'strategies');
            $default = is_string($root->default ?? null) ? $root->default : null;
        } elseif ($root instanceof \stdClass) {
            $items = [$root];
        } else {
            $items = self::list($root, 'the document');
        }

        $raw = [];
        foreach ($items as $i => $item) {
            $id = $item instanceof \stdClass ? $item->id ?? null : null;
            if (!$item instanceof \stdClass || !is_string($id)) {
                throw new AppDimensException(sprintf('strategies[%d] must be an object with an "id"', $i));
            }
            if (isset($raw['=' . $id])) {
                throw new AppDimensException(sprintf('duplicate strategy id "%s"', $id));
            }
            $raw['=' . $id] = $item; // the prefix keeps ids such as "1" as text
        }

        $built = [];
        $build = static function (string $id, array $children) use (&$build, &$built, $raw, $lookup): ScalingStrategy {
            if (isset($built[$id])) {
                return $built[$id];
            }
            if (in_array($id, $children, true)) {
                throw new AppDimensException('cyclic "extends": ' . implode(' → ', [...$children, $id]));
            }
            $object = $raw['=' . $id];
            $parentId = is_string($object->extends ?? null) ? $object->extends : null;
            $parent = null;
            if ($parentId !== null) {
                $parent = isset($raw['=' . $parentId]) ? $build($parentId, [...$children, $id]) : $lookup($parentId);
                if ($parent === null) {
                    throw new AppDimensException(sprintf('"%s" extends the unknown strategy "%s"', $id, $parentId));
                }
            }
            try {
                return $built[$id] = new ScalingStrategy($id, self::config($object, $parent->config ?? new Config(), $id));
            } catch (AppDimensException $e) {
                throw str_starts_with($e->getMessage(), $id) ? $e : new AppDimensException($id . ': ' . $e->getMessage(), 0, $e);
            }
        };
        $strategies = [];
        foreach ($raw as $item) {
            $strategies[$item->id] = $build($item->id, []);
        }
        if ($default !== null && !isset($strategies[$default]) && $lookup($default) === null) {
            throw new AppDimensException(sprintf('unknown default strategy "%s"', $default));
        }

        return new self($strategies, $default);
    }

    /** @param iterable<ScalingStrategy> $strategies */
    public static function toJson(iterable $strategies, ?string $default = null, int $flags = 0): string
    {
        $document = ['version' => self::VERSION];
        if ($default !== null) {
            $document['default'] = $default;
        }
        $document['strategies'] = [];
        foreach ($strategies as $strategy) {
            $document['strategies'][] = self::write($strategy);
        }

        return json_encode($document, $flags | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // ── Reading ──────────────────────────────────────────────────────────────

    private static function config(\stdClass $o, Config $parent, string $path): Config
    {
        $changes = self::fields($o, $path);
        foreach (['clamp' => ['minFactor', 'maxFactor'], 'valueClamp' => ['minValue', 'maxValue'], 'formula' => ['formula']] as $key => $names) {
            if (property_exists($o, $key) && $o->$key === null) {
                $changes = array_fill_keys($names, null) + $changes; // an explicit null drops the inherited one
            }
        }
        $rules = $parent->rules;
        foreach (self::list($o->rules ?? [], $path . '.rules') as $i => $rule) {
            $at = sprintf('%s.rules[%d]', $path, $i);
            $rule = self::object($rule, $at) ?? throw new AppDimensException($at . ' must be an object');
            $set = self::object($rule->set ?? null, $at . '.set') ?? throw new AppDimensException($at . '.set is required');
            $when = self::object($rule->when ?? null, $at . '.when') ?? new \stdClass();
            $name = $rule->name ?? null;
            $rules[] = new Rule(self::condition($when, $at . '.when'), self::fields($set, $at . '.set'), is_string($name) ? $name : null);
        }

        return $parent->with($changes + ['rules' => $rules]);
    }

    /** @return array<string, mixed> only the fields that are present, by property name of Config */
    private static function fields(\stdClass $o, string $path): array
    {
        $clamp = self::object($o->clamp ?? null, $path . '.clamp');
        $valueClamp = self::object($o->valueClamp ?? null, $path . '.valueClamp');
        $fields = [
            'multiplier' => self::number($o, 'multiplier', $path),
            'minFactor' => $clamp === null ? null : self::number($clamp, 'min', $path . '.clamp'),
            'maxFactor' => $clamp === null ? null : self::number($clamp, 'max', $path . '.clamp'),
            'minValue' => $valueClamp === null ? null : self::number($valueClamp, 'min', $path . '.valueClamp'),
            'maxValue' => $valueClamp === null ? null : self::number($valueClamp, 'max', $path . '.valueClamp'),
            'ignoreMultiWindow' => self::boolean($o, 'ignoreMultiWindow', $path),
        ];
        // The reference implementation ignores `reference` and `axis` of another type instead of refusing them.
        $reference = $o->reference ?? null;
        if ($reference instanceof \stdClass) {
            $fields['reference'] = new ReferenceScreen(
                self::number($reference, 'width', $path . '.reference') ?? 300.0,
                self::number($reference, 'height', $path . '.reference') ?? 533.0,
            );
        }
        if (is_string($o->axis ?? null)) {
            $fields['axis'] = Axis::fromName($o->axis);
        }
        if (isset($o->curve)) {
            $fields['curve'] = self::curve($o->curve, $path . '.curve');
        }
        $ratio = $o->aspectRatio ?? null;
        if ($ratio instanceof \stdClass) {
            $fields['aspectRatio'] = self::boolean($ratio, 'enabled', $path . '.aspectRatio') ?? true;
            $fields['sensitivity'] = self::number($ratio, 'sensitivity', $path . '.aspectRatio');
        } elseif ($ratio !== null) {
            $fields['aspectRatio'] = self::boolean($o, 'aspectRatio', $path);
        }
        $fields['sensitivity'] ??= self::number($o, 'sensitivity', $path);
        $fields = array_filter($fields, static fn (mixed $value): bool => $value !== null);

        $font = $o->fontScale ?? null;
        if ($font !== null) {
            $max = $font instanceof \stdClass ? self::number($font, 'max', $path . '.fontScale') : null;
            if ($font !== 'follow' && $font !== 'ignore' && !($max > 0.0)) {
                throw new AppDimensException($path . '.fontScale must be "follow", "ignore" or {"max": number above 0}');
            }
            $fields['followFontScale'] = $font !== 'ignore';
            $fields['maxFontScale'] = $max;
        }
        $formula = $o->formula ?? null;
        if ($formula !== null) {
            if (!is_string($formula)) {
                throw new AppDimensException($path . '.formula must be text');
            }
            $fields['formula'] = Expression::parse($formula);
        }

        return $fields;
    }

    private static function curve(mixed $v, string $path): Curve
    {
        if (is_string($v)) {
            $v = (object) ['type' => $v];
        }
        $type = $v instanceof \stdClass && is_string($v->type ?? null) ? CurveType::tryFrom($v->type) : null;
        if (!$v instanceof \stdClass || $type === null || $type === CurveType::CODE) {
            throw new AppDimensException($path . ' must be linear, power, logarithmic, interpolated, constant, breakpoints or expression');
        }
        if ($type === CurveType::EXPRESSION) {
            return is_string($v->expression ?? null) ? Curve::expression($v->expression) : throw new AppDimensException($path . '.expression is required');
        }
        if ($type === CurveType::BREAKPOINTS) {
            $points = [];
            foreach (self::list($v->points ?? null, $path . '.points') as $i => $point) {
                $at = sprintf('%s.points[%d]', $path, $i);
                $point = self::object($point, $at);
                $position = $point === null ? null : self::number($point, 'at', $at);
                $factor = $point === null ? null : self::number($point, 'factor', $at);
                if ($position === null || $factor === null) {
                    throw new AppDimensException($at . ' needs "at" and "factor"');
                }
                $points[] = [$position, $factor];
            }

            return Curve::breakpoints($points);
        }

        return match ($type) {
            CurveType::POWER => Curve::power(self::number($v, 'exponent', $path) ?? 0.75),
            CurveType::LOGARITHMIC => Curve::logarithmic(self::number($v, 'k', $path) ?? 0.4),
            CurveType::INTERPOLATED => Curve::interpolated(self::number($v, 't', $path) ?? 0.5),
            CurveType::CONSTANT => Curve::constant(self::number($v, 'factor', $path) ?? 1.0),
            default => Curve::linear(),
        };
    }

    private static function condition(\stdClass $o, string $path): Condition
    {
        $ranges = [];
        foreach (Condition::RANGES as $key) {
            $range = self::object($o->$key ?? null, "$path.$key");
            if ($range !== null) {
                $ranges[$key] = [self::number($range, 'min', "$path.$key"), self::number($range, 'max', "$path.$key")];
            }
        }
        $devices = null;
        if (isset($o->device)) {
            $devices = [];
            foreach (is_string($o->device) ? [$o->device] : self::list($o->device, $path . '.device') as $name) {
                $devices[] = (is_string($name) ? DeviceClass::tryFrom(strtolower($name)) : null)
                    ?? throw new AppDimensException(sprintf('%s.device: expected %s', $path, implode(', ', array_column(DeviceClass::cases(), 'value'))));
            }
        }
        $orientation = is_string($o->orientation ?? null) ? $o->orientation : null;
        if (!in_array($orientation, [null, 'portrait', 'landscape'], true)) {
            throw new AppDimensException($path . '.orientation must be "portrait" or "landscape"');
        }

        return new Condition($ranges, $devices, $orientation === null ? null : $orientation === 'landscape', self::boolean($o, 'multiWindow', $path));
    }

    private static function number(\stdClass $o, string $key, string $path): ?float
    {
        $value = $o->$key ?? null;
        if ($value === null) {
            return null;
        }
        // The reference keeps numbers in 32 bits, so what overflows there is refused here too.
        if ((!is_int($value) && !is_float($value)) || !(abs($value) <= 3.4028235e38)) {
            throw new AppDimensException("$path.$key must be a finite number");
        }

        return (float) $value;
    }

    private static function boolean(\stdClass $o, string $key, string $path): ?bool
    {
        $value = $o->$key ?? null;

        return $value === null || is_bool($value) ? $value : throw new AppDimensException("$path.$key must be true or false");
    }

    private static function object(mixed $value, string $path): ?\stdClass
    {
        return $value === null || $value instanceof \stdClass ? $value : throw new AppDimensException($path . ' must be an object');
    }

    /** @return list<mixed> */
    private static function list(mixed $value, string $path): array
    {
        return is_array($value) ? array_values($value) : throw new AppDimensException($path . ' must be an array');
    }

    /**
     * @param array<mixed> $array
     *
     * @return \stdClass|array<mixed>
     */
    private static function fromArray(array $array): \stdClass|array
    {
        $out = [];
        foreach ($array as $key => $value) {
            if ($value === [] && in_array($key, self::OBJECTS, true)) {
                $value = new \stdClass();
            }
            $out[$key] = is_array($value) ? self::fromArray($value) : $value;
        }

        return array_is_list($out) ? $out : (object) $out;
    }

    // ── Writing ──────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private static function write(ScalingStrategy $strategy): array
    {
        $c = $strategy->config;
        $defaults = new Config();
        $fields = [];
        foreach (get_object_vars($c) as $name => $value) {
            if ($name !== 'rules' && $value !== null && $value != $defaults->$name) {
                $fields[$name] = $value;
            }
        }
        $out = ['id' => $strategy->id] + self::writeFields($fields);
        foreach ($c->rules as $rule) {
            $when = [];
            if ($rule->when->devices !== null) {
                $when['device'] = array_column($rule->when->devices, 'value');
            }
            if ($rule->when->landscape !== null) {
                $when['orientation'] = $rule->when->landscape ? 'landscape' : 'portrait';
            }
            foreach ($rule->when->ranges as $name => [$min, $max]) {
                $when[$name] = self::range($min, $max);
            }
            if ($rule->when->multiWindow !== null) {
                $when['multiWindow'] = $rule->when->multiWindow;
            }
            $out['rules'][] = ($rule->name === null ? [] : ['name' => $rule->name])
                + ['when' => (object) $when, 'set' => (object) self::writeFields($rule->set)];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $f
     *
     * @return array<string, mixed>
     */
    private static function writeFields(array $f): array
    {
        $out = [];
        if (($f['reference'] ?? null) instanceof ReferenceScreen) {
            $out['reference'] = ['width' => $f['reference']->width, 'height' => $f['reference']->height];
        }
        if (($f['axis'] ?? null) instanceof Axis) {
            $out['axis'] = $f['axis']->value;
        }
        if (($f['curve'] ?? null) instanceof Curve) {
            $out['curve'] = self::writeCurve($f['curve']);
        }
        foreach (['clamp' => ['minFactor', 'maxFactor'], 'valueClamp' => ['minValue', 'maxValue']] as $key => [$min, $max]) {
            if (isset($f[$min]) || isset($f[$max])) {
                $out[$key] = self::range($f[$min] ?? null, $f[$max] ?? null);
            }
        }
        foreach (['multiplier', 'aspectRatio', 'sensitivity', 'ignoreMultiWindow'] as $key) {
            if (isset($f[$key])) {
                $out[$key] = $f[$key];
            }
        }
        if (isset($f['maxFontScale'])) {
            $out['fontScale'] = ['max' => $f['maxFontScale']];
        } elseif (isset($f['followFontScale'])) {
            $out['fontScale'] = $f['followFontScale'] ? 'follow' : 'ignore';
        }
        if (isset($f['formula'])) {
            $out['formula'] = $f['formula'] instanceof Expression ? $f['formula']->source : throw new AppDimensException('a strategy made of PHP code cannot be written to JSON');
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function writeCurve(Curve $curve): array
    {
        $out = ['type' => $curve->type->value];

        return match ($curve->type) {
            CurveType::LINEAR => $out,
            CurveType::POWER => $out + ['exponent' => $curve->parameter],
            CurveType::LOGARITHMIC => $out + ['k' => $curve->parameter],
            CurveType::INTERPOLATED => $out + ['t' => $curve->parameter],
            CurveType::CONSTANT => $out + ['factor' => $curve->parameter],
            CurveType::BREAKPOINTS => $out + ['points' => array_map(static fn (array $p): array => ['at' => $p[0], 'factor' => $p[1]], $curve->points ?? [])],
            CurveType::EXPRESSION => $out + ['expression' => $curve->expression?->source],
            CurveType::CODE => throw new AppDimensException('a strategy made of PHP code cannot be written to JSON'),
        };
    }

    private static function range(mixed $min, mixed $max): \stdClass
    {
        return (object) array_filter(['min' => $min, 'max' => $max], static fn (mixed $v): bool => $v !== null);
    }
}
