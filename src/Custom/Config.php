<?php

declare(strict_types=1);

namespace AppDimens\Custom;

use AppDimens\AppDimensException;
use AppDimens\DimenMetrics;

/** Everything that defines a custom strategy, after inheritance. */
final class Config
{
    /**
     * @param float|null $maxFontScale largest font scale to follow; null follows it without a limit
     * @param Expression|(\Closure(float, float, DimenMetrics): float)|null $formula closure: (base, scaled, screen)
     * @param list<Rule> $rules
     */
    public function __construct(
        public readonly ReferenceScreen $reference = new ReferenceScreen(),
        public readonly Axis $axis = Axis::SMALLEST_WIDTH,
        public readonly ?Curve $curve = null,
        public readonly float $multiplier = 1.0,
        public readonly ?float $minFactor = null,
        public readonly ?float $maxFactor = null,
        public readonly ?float $minValue = null,
        public readonly ?float $maxValue = null,
        public readonly bool $aspectRatio = false,
        public readonly ?float $sensitivity = null,
        public readonly bool $followFontScale = true,
        public readonly ?float $maxFontScale = null,
        public readonly bool $ignoreMultiWindow = false,
        public readonly Expression|\Closure|null $formula = null,
        public readonly array $rules = [],
    ) {
    }

    /** @param array<string, mixed> $changes by property name; null also replaces */
    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }

    /** Throws when a minimum is above its maximum, here or after any rule. */
    public function validate(): self
    {
        if ($this->minFactor !== null && $this->maxFactor !== null && $this->minFactor > $this->maxFactor) {
            throw new AppDimensException('clamp: the minimum is above the maximum');
        }
        if ($this->minValue !== null && $this->maxValue !== null && $this->minValue > $this->maxValue) {
            throw new AppDimensException('valueClamp: the minimum is above the maximum');
        }
        if (($this->minValue ?? 0.0) < 0.0 || ($this->maxValue ?? 0.0) < 0.0) {
            throw new AppDimensException('valueClamp: the limits must not be negative');
        }
        foreach ($this->rules as $rule) {
            $this->with(['rules' => []] + $rule->set)->validate();
        }

        return $this;
    }

    /** True when the result is not simply `value × something`: bounds on the value, or a formula that is not `base × X`. */
    public function dependsOnValue(): bool
    {
        if ($this->minValue !== null || $this->maxValue !== null || self::transforms($this->formula)) {
            return true;
        }
        foreach ($this->rules as $rule) {
            if (isset($rule->set['minValue']) || isset($rule->set['maxValue']) || self::transforms($rule->set['formula'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private static function transforms(mixed $formula): bool
    {
        return $formula !== null && !($formula instanceof Expression && $formula->isProportional());
    }
}
