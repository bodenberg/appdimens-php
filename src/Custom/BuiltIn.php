<?php

declare(strict_types=1);

namespace AppDimens\Custom;

/** The strategies every document can extend: 7 built-ins and 6 presets, by id and ignoring case. */
final class BuiltIn
{
    private const DEFINITIONS = [
        'scaled' => [],
        'power' => ['curve' => 'power'],
        'logarithmic' => ['curve' => 'logarithmic'],
        'interpolated' => ['curve' => 'interpolated'],
        'diagonal' => ['axis' => 'diagonal'],
        'perimeter' => ['axis' => 'perimeter'],
        'fixed' => ['curve' => 'constant'],
        // Presets
        'tabletFriendly' => ['clamp' => ['max' => 1.8], 'rules' => [
            ['name' => 'large', 'when' => ['device' => ['tablet', 'desktop']], 'set' => ['curve' => ['type' => 'power', 'exponent' => 0.5]]],
        ]],
        'compactFirst' => ['reference' => ['width' => 360, 'height' => 640], 'curve' => 'interpolated', 'clamp' => ['min' => 0.9, 'max' => 1.4]],
        'tvSafe' => ['rules' => [
            ['name' => 'tv', 'when' => ['device' => 'tv'], 'set' => ['axis' => 'height', 'reference' => ['width' => 960, 'height' => 540], 'clamp' => ['min' => 1, 'max' => 2]]],
        ]],
        'wearable' => ['rules' => [
            ['name' => 'watch', 'when' => ['device' => 'watch'], 'set' => ['axis' => 'min', 'reference' => ['width' => 192, 'height' => 192], 'clamp' => ['min' => 0.85, 'max' => 1.15]]],
        ]],
        'gameHud' => ['axis' => 'min', 'curve' => ['type' => 'power', 'exponent' => 0.85], 'aspectRatio' => true, 'clamp' => ['min' => 0.75, 'max' => 2.5], 'fontScale' => 'ignore'],
        'readableText' => ['curve' => 'logarithmic', 'fontScale' => ['max' => 1.3]],
    ];

    /** @var array<string, ScalingStrategy> */
    private static array $made = [];

    public static function find(string $id): ?ScalingStrategy
    {
        foreach (self::DEFINITIONS as $name => $fields) {
            if (strcasecmp($name, $id) === 0) {
                return self::$made[$name] ??= ScalingStrategy::define(['id' => $name] + $fields);
            }
        }

        return null;
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    private function __construct()
    {
    }
}
