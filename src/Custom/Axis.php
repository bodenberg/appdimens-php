<?php

declare(strict_types=1);

namespace AppDimens\Custom;

use AppDimens\AppDimensException;

/** Measure of the screen that a custom strategy compares with its reference. */
enum Axis: string
{
    case SMALLEST_WIDTH = 'smallestWidth';
    case WIDTH = 'width';
    case HEIGHT = 'height';
    case MIN = 'min';
    case MAX = 'max';
    case DIAGONAL = 'diagonal';
    case PERIMETER = 'perimeter';

    /** Ignores case and also takes `smallest_width`. */
    public static function fromName(string $name): self
    {
        $wanted = strtolower($name);
        foreach (self::cases() as $axis) {
            if (strtolower($axis->value) === $wanted) {
                return $axis;
            }
        }
        if ($wanted === 'smallest_width') {
            return self::SMALLEST_WIDTH;
        }
        throw new AppDimensException(sprintf('unknown axis "%s" (expected %s)', $name, implode(', ', array_column(self::cases(), 'value'))));
    }

    public function read(float $width, float $height, float $smallestWidth): float
    {
        return match ($this) {
            self::SMALLEST_WIDTH => $smallestWidth,
            self::WIDTH => $width,
            self::HEIGHT => $height,
            self::MIN => min($width, $height),
            self::MAX => max($width, $height),
            self::DIAGONAL => sqrt($width * $width + $height * $height),
            self::PERIMETER => $width + $height,
        };
    }
}
