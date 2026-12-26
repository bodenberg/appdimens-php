<?php

declare(strict_types=1);

namespace AppDimens\Custom;

/** Changes some fields of a strategy on the screens that match. */
final class Rule
{
    /** @param array<string, mixed> $set fields of {@see Config} */
    public function __construct(
        public readonly Condition $when,
        public readonly array $set,
        public readonly ?string $name = null,
    ) {
    }
}
