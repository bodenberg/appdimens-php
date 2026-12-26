<?php

declare(strict_types=1);

namespace AppDimens\Custom;

use AppDimens\AppDimensException;
use AppDimens\DimenMetrics;

/** Screen of the design, where a custom strategy gives 1. */
final class ReferenceScreen
{
    public function __construct(
        public readonly float $width = DimenMetrics::BASE_WIDTH,
        public readonly float $height = DimenMetrics::BASE_HEIGHT,
    ) {
        if (!($width > 0.0 && $height > 0.0 && is_finite($width) && is_finite($height))) {
            throw new AppDimensException('the reference width and height must be > 0');
        }
    }

    public function read(Axis $axis): float
    {
        return $axis->read($this->width, $this->height, min($this->width, $this->height));
    }
}
