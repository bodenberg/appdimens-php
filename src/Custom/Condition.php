<?php

declare(strict_types=1);

namespace AppDimens\Custom;

use AppDimens\DeviceClass;
use AppDimens\DimenMetrics;

/** The `when` of a rule. Everything present must hold; in a range the minimum is included and the maximum is not. */
final class Condition
{
    public const RANGES = ['smallestWidth', 'width', 'height', 'aspectRatio'];

    /**
     * @param array<string, array{?float, ?float}> $ranges by name in RANGES
     * @param list<DeviceClass>|null $devices
     */
    public function __construct(
        public readonly array $ranges = [],
        public readonly ?array $devices = null,
        public readonly ?bool $landscape = null,
        public readonly ?bool $multiWindow = null,
    ) {
    }

    public function matches(DimenMetrics $m): bool
    {
        if (($this->devices !== null && !in_array($m->device, $this->devices, true))
            || ($this->landscape !== null && $m->landscape !== $this->landscape)
            || ($this->multiWindow !== null && $m->multiWindow !== $this->multiWindow)) {
            return false;
        }
        foreach ($this->ranges as $name => [$min, $max]) {
            $value = match ($name) {
                'smallestWidth' => $m->smallestWidth,
                'width' => $m->width,
                'height' => $m->height,
                default => $m->aspectRatio,
            };
            if (($min !== null && $value < $min) || ($max !== null && $value >= $max)) {
                return false;
            }
        }

        return true;
    }
}
