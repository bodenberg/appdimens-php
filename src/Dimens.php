<?php

declare(strict_types=1);

namespace AppDimens;

use AppDimens\Css\Literals;
use AppDimens\Custom\ScalingStrategy;
use AppDimens\Custom\StrategyRegistry;

/**
 * Calculates sizes for one known screen, page or canvas.
 *
 * ```php
 * $d = new Dimens(new DimenMetrics(width: 411, height: 891, density: 2.625));
 * $d->sdp(16);        // 21.92 dp
 * $d->ssp(14);        // text, with the user's font scale
 * $d->sdpPx(16);      // physical pixels
 * $d->dimen('16asdp'); // the same names inside text
 * ```
 *
 * Every AppDimens name is a method: `<strategy><s|h|w><dp|sp|em>[Px][a|i|ia][Ph|Lh|Pw|Lw]`. The object never changes, so
 * it is safe in long-running servers; make another one for another screen.
 *
 * For web pages, where only the browser knows the screen, use {@see Css\Stylesheet} and {@see Css\Literals}.
 *
 * @method float sdp(float $value)   scaled, smallest width
 * @method float hdp(float $value)   scaled, height
 * @method float wdp(float $value)   scaled, width
 * @method float ssp(float $value)   scaled text
 * @method float hsp(float $value)
 * @method float wsp(float $value)
 * @method float sem(float $value)   scaled text without the font scale
 * @method float hem(float $value)
 * @method float wem(float $value)
 * @method float sdpa(float $value)  with aspect ratio
 * @method float sdpi(float $value)  ignoring multi-window
 * @method float sdpia(float $value)
 * @method float sdpPx(float $value) physical pixels
 * @method float hdpPx(float $value)
 * @method float wdpPx(float $value)
 * @method float sspPx(float $value)
 * @method float semPx(float $value)
 * @method float psdp(float $value)  percent
 * @method float phdp(float $value)
 * @method float pwdp(float $value)
 * @method float pssp(float $value)
 * @method float pwsdp(float $value) power
 * @method float pwhdp(float $value)
 * @method float pwwdp(float $value)
 * @method float pwssp(float $value)
 * @method float fsdp(float $value)  fluid
 * @method float fhdp(float $value)
 * @method float fwdp(float $value)
 * @method float fssp(float $value)
 * @method float asdp(float $value)  auto
 * @method float ahdp(float $value)
 * @method float awdp(float $value)
 * @method float assp(float $value)
 * @method float dgsdp(float $value) diagonal
 * @method float dgssp(float $value)
 * @method float flsdp(float $value) fill
 * @method float flssp(float $value)
 * @method float ftsdp(float $value) fit
 * @method float ftssp(float $value)
 * @method float isdp(float $value)  interpolated
 * @method float ihdp(float $value)
 * @method float iwdp(float $value)
 * @method float issp(float $value)
 * @method float logsdp(float $value) logarithmic
 * @method float loghdp(float $value)
 * @method float logwdp(float $value)
 * @method float logssp(float $value)
 * @method float prsdp(float $value) perimeter
 * @method float prssp(float $value)
 * @method float dsdp(float $value)  density
 * @method float dssp(float $value)
 */
final class Dimens
{
    private const VALUE = '/^\s*(-?(?:\d+(?:\.\d*)?|\.\d+))([A-Za-z]+)\s*$/D';

    /** @var array<string, float> factors already calculated, by name */
    private array $factors = [];

    public function __construct(
        public readonly DimenMetrics $metrics = new DimenMetrics(),
        public readonly StrategyRegistry $strategies = new StrategyRegistry(),
    ) {
    }

    /** @param array<int, mixed> $arguments */
    public function __call(string $name, array $arguments): float
    {
        if (!isset($arguments[0]) || (!is_int($arguments[0]) && !is_float($arguments[0]))) {
            throw new AppDimensException(sprintf('%s() needs a number', $name));
        }

        return $arguments[0] * ($this->factors[$name] ?? $this->factor($name));
    }

    /** What multiplies a value: `factor('asdp')`. Useful in loops and to feed another tool. */
    public function factor(string $name): float
    {
        return $this->factors[$name] ??= Token::parse($name)->factor($this->metrics);
    }

    /**
     * Resolves text such as `16sdp`, `14ssp`, `16cdp-brand`, `12px`, `5mm` or `10spaceW` to dp (or pixels for a `Px` name).
     * A number passes through.
     */
    public function dimen(string|int|float $literal): float
    {
        if (!is_string($literal)) {
            return (float) $literal;
        }
        $custom = Literals::custom($literal);
        if ($custom !== null) {
            return $custom['text'] ? $this->csp($custom['value'], $custom['id']) : $this->cdp($custom['value'], $custom['id']);
        }
        if (preg_match(self::VALUE, $literal, $m) !== 1) {
            throw new AppDimensException(sprintf('"%s" is not a size (expected something like 16sdp, 14ssp or 12px)', $literal));
        }
        $value = (float) $m[1];

        return match ($m[2]) {
            'dp' => $value,
            'px' => $value / $this->metrics->density,
            'mm' => $this->mm($value),
            'cm' => $this->cm($value),
            'inch', 'in' => $this->inch($value),
            'spaceW' => $this->spaceW($value),
            'spaceH' => $this->spaceH($value),
            'spaceSw' => $this->spaceSw($value),
            default => $value * $this->factor($m[2]),
        };
    }

    /**
     * Replaces the names in a CSS value by CSS pixels: `8sdp 16sdp` → `10.96px 21.92px`. For output whose size is known,
     * such as HTML e-mail or a PDF made from HTML.
     */
    public function css(string $value): string
    {
        return Literals::replace($value, fn (string $literal): string => Css\Number::px($this->dimen($literal)));
    }

    /** Any combination of options, with your own aspect-ratio sensitivity if needed. */
    public function resolve(
        float $value,
        Strategy $strategy = Strategy::SCALED,
        DpQualifier $qualifier = DpQualifier::SMALL_WIDTH,
        Inverter $inverter = Inverter::DEFAULT,
        Kind $kind = Kind::DP,
        bool $px = false,
        bool $aspectRatio = false,
        bool $ignoreMultiWindow = false,
        ?float $sensitivity = null,
    ): float {
        $value *= $strategy->factor($this->metrics, $qualifier, $inverter, $aspectRatio, $ignoreMultiWindow, $sensitivity);
        if ($kind === Kind::SP) {
            $value *= $this->metrics->fontScale;
        }

        return $px ? $value * $this->metrics->density : $value;
    }

    // ── Custom strategies: an instance, an id, a text formula, or null for the default ──

    public function cdp(float $value, ScalingStrategy|string|null $strategy = null): float
    {
        return $this->strategies->pick($strategy)->resolve($this->metrics)->dp($value);
    }

    public function cdpPx(float $value, ScalingStrategy|string|null $strategy = null): float
    {
        return $this->cdp($value, $strategy) * $this->metrics->density;
    }

    /** Text, with the font-scale policy of the strategy. */
    public function csp(float $value, ScalingStrategy|string|null $strategy = null): float
    {
        return $this->strategies->pick($strategy)->resolve($this->metrics)->sp($value);
    }

    public function cspPx(float $value, ScalingStrategy|string|null $strategy = null): float
    {
        return $this->csp($value, $strategy) * $this->metrics->density;
    }

    // ── Percentage of the screen and physical units, in dp ──

    public function spaceW(float $percent): float
    {
        return $percent / 100.0 * $this->metrics->width;
    }

    public function spaceH(float $percent): float
    {
        return $percent / 100.0 * $this->metrics->height;
    }

    public function spaceSw(float $percent): float
    {
        return $percent / 100.0 * $this->metrics->smallestWidth;
    }

    public function mm(float $value): float
    {
        return Units::toDp($value, UnitType::MM, $this->metrics);
    }

    public function cm(float $value): float
    {
        return Units::toDp($value, UnitType::CM, $this->metrics);
    }

    public function inch(float $value): float
    {
        return Units::toDp($value, UnitType::INCH, $this->metrics);
    }

    // ── Another value on some screens ──

    /** `$landscapeValue` in landscape, `$value` otherwise. */
    public function rotate(float $value, float $landscapeValue, string $name = 'sdp'): float
    {
        return ($this->metrics->landscape ? $landscapeValue : $value) * $this->factor($name);
    }

    /** `$modeValue` on that kind of device, `$value` otherwise. */
    public function mode(float $value, UiModeType $mode, float $modeValue, string $name = 'sdp'): float
    {
        return ($this->metrics->uiMode === $mode ? $modeValue : $value) * $this->factor($name);
    }

    /**
     * Value of the largest threshold reached: `qualifier(16, [600 => 24, 840 => 32])`.
     *
     * @param array<int, float|int> $values by minimum size in dp
     */
    public function qualifier(float $value, array $values, string $name = 'sdp', DpQualifier $axis = DpQualifier::SMALL_WIDTH): float
    {
        krsort($values);
        foreach ($values as $min => $other) {
            if ($this->metrics->axis($axis) >= $min) {
                $value = $other;
                break;
            }
        }

        return $value * $this->factor($name);
    }
}
