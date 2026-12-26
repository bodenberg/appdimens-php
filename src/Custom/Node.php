<?php

declare(strict_types=1);

namespace AppDimens\Custom;

/** A parsed piece of a formula. @internal */
final class Node
{
    /**
     * @param \Closure(array<string, float>): float $run
     * @param bool $readsValue reads `base`, `scaled` or `factor`
     * @param (\Closure(array<string, float>): float)|null $coefficient X, when the piece is exactly `base × X`
     */
    public function __construct(
        public readonly \Closure $run,
        public readonly bool $readsValue = false,
        public readonly ?\Closure $coefficient = null,
    ) {
    }
}
