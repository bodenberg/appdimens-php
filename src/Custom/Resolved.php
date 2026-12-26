<?php

declare(strict_types=1);

namespace AppDimens\Custom;

use AppDimens\AppDimensException;
use AppDimens\DimenMetrics;
use AppDimens\Strategy;

/** A custom strategy worked out for one screen. */
final class Resolved
{
    public readonly float $factor;
    /** @var list<string> names of the rules that matched, in order */
    public readonly array $rules;
    /** Settings after the rules. */
    public readonly Config $config;
    public readonly float $axis;
    public readonly float $reference;
    private readonly bool $skipFormula;
    /** `X` of a formula `base * X`. */
    private readonly ?float $coefficient;

    public function __construct(Config $config, public readonly DimenMetrics $metrics)
    {
        $rules = [];
        $all = $config->rules;
        foreach ($all as $i => $rule) {
            if ($rule->when->matches($metrics)) {
                $config = $config->with($rule->set);
                $rules[] = $rule->name ?? '#' . $i;
            }
        }
        $this->rules = $rules;
        $this->config = $config;
        $this->axis = $config->axis->read($metrics->width, $metrics->height, $metrics->smallestWidth);
        $this->reference = $config->reference->read($config->axis);
        $this->skipFormula = $config->ignoreMultiWindow && $metrics->multiWindow;
        $this->factor = $this->skipFormula ? 1.0 : $this->calculate();
        $formula = $config->formula;
        $this->coefficient = !$this->skipFormula && $formula instanceof Expression && $formula->isProportional()
            ? $formula->evaluateCoefficient($this->variables())
            : null;
    }

    private function calculate(): float
    {
        $c = $this->config;
        $factor = ($c->curve ?? Curve::linear())->factor($this->ratio(), $this->axis, $this->reference, $c->reference, $this->metrics) * $c->multiplier;
        if ($c->aspectRatio) {
            $factor *= 1.0 + ($c->sensitivity ?? Strategy::SENSITIVITY_DEFAULT) * $this->metrics->logAspectRatio;
        }
        if (!is_finite($factor)) {
            throw new AppDimensException('the custom strategy gives a factor that is not finite on this screen');
        }
        if ($c->minFactor !== null && $factor < $c->minFactor) {
            $factor = $c->minFactor;
        }

        return $c->maxFactor !== null && $factor > $c->maxFactor ? $c->maxFactor : $factor;
    }

    /** Layout size in dp. */
    public function dp(float $base): float
    {
        if ($this->coefficient !== null) {
            return $base * $this->coefficient;
        }
        $c = $this->config;
        $scaled = $base * $this->factor;
        if ($scaled != 0.0 && ($c->minValue !== null || $c->maxValue !== null)) {
            $size = abs($scaled);
            $size = $c->minValue !== null && $size < $c->minValue ? $c->minValue : $size;
            $size = $c->maxValue !== null && $size > $c->maxValue ? $c->maxValue : $size;
            $scaled = $scaled < 0.0 ? -$size : $size;
        }
        if ($c->formula === null || $this->skipFormula) {
            return $scaled;
        }
        if ($c->formula instanceof \Closure) {
            return (float) ($c->formula)($base, $scaled, $this->metrics);
        }

        return $c->formula->evaluate(['base' => $base, 'scaled' => $scaled, 'factor' => $this->factor] + $this->variables());
    }

    /** Text size in dp, with the strategy's font-scale policy already applied. */
    public function sp(float $base): float
    {
        return $this->dp($base) * $this->fontScale();
    }

    /** Font scale after the policy (`follow`, `ignore` or a maximum). */
    public function fontScale(): float
    {
        if (!$this->config->followFontScale) {
            return 1.0;
        }

        return min($this->metrics->fontScale, $this->config->maxFontScale ?? INF);
    }

    private function ratio(): float
    {
        return $this->axis / $this->reference;
    }

    /** @return array<string, float> */
    private function variables(): array
    {
        return Expression::variables($this->metrics, $this->ratio(), $this->axis, $this->reference, $this->config->reference);
    }
}
