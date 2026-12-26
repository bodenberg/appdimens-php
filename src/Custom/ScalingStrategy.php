<?php

declare(strict_types=1);

namespace AppDimens\Custom;

use AppDimens\AppDimensException;
use AppDimens\Dimens;
use AppDimens\DimenMetrics;

/** Your own scaling rule. Immutable, and the same JSON works in every AppDimens library. */
final class ScalingStrategy
{
    public readonly Config $config;
    /** True when CSS cannot express the strategy as one factor, see {@see Config::dependsOnValue()}. */
    public readonly bool $dependsOnValue;
    private ?Resolved $last = null;

    public function __construct(public readonly string $id, Config $config)
    {
        if (trim($id) === '') {
            throw new AppDimensException('a strategy id must not be blank');
        }
        $this->config = $config->validate();
        $this->dependsOnValue = $config->dependsOnValue();
    }

    /**
     * From the fields of the JSON document, as a PHP array: `['id' => 'brand', 'extends' => 'power', 'clamp' => ['max' => 2]]`.
     *
     * @param array<string, mixed> $fields
     */
    public static function define(array $fields): self
    {
        $strategies = Document::parse(['strategies' => [$fields]])->strategies;

        return reset($strategies) ?: throw new AppDimensException('the strategy is empty');
    }

    /** A text formula that gives the final value: `ScalingStrategy::formula('base * pow(sw / 360, 0.8)')`. */
    public static function formula(string $formula, ?string $id = null): self
    {
        return new self($id ?? 'formula:' . $formula, new Config(formula: Expression::parse($formula)));
    }

    /**
     * A factor calculated by your code. It cannot be written to JSON.
     *
     * @param callable(DimenMetrics): float $factor
     */
    public static function factorFrom(string $id, callable $factor): self
    {
        return new self($id, new Config(curve: Curve::code($factor(...))));
    }

    /**
     * The final value calculated by your code: `fn (float $base, float $scaled, DimenMetrics $screen): float`.
     *
     * @param callable(float, float, DimenMetrics): float $value
     */
    public static function valueFrom(string $id, callable $value): self
    {
        return new self($id, new Config(formula: $value(...)));
    }

    /** Works the strategy out for a screen. The last screen is remembered, so repeated calls are cheap. */
    public function resolve(DimenMetrics|Dimens $screen): Resolved
    {
        $metrics = $screen instanceof Dimens ? $screen->metrics : $screen;
        if ($this->last === null || $this->last->metrics !== $metrics) {
            $this->last = new Resolved($this->config, $metrics);
        }

        return $this->last;
    }

    /** Suffix of the CSS custom properties: `--cdp-<name>` and `--csp-<name>`. */
    public function cssName(): string
    {
        if (str_starts_with($this->id, 'formula:')) {
            return 'formula-' . hash('fnv1a32', substr($this->id, 8));
        }

        return (string) preg_replace('/[^A-Za-z0-9_-]/u', '_', $this->id);
    }
}
