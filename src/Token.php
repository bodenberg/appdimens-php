<?php

declare(strict_types=1);

namespace AppDimens;

/**
 * A short name taken apart: `asdpa`, `hdpLw`, `logssp`, `sdpPxiaPh`…
 *
 * Grammar: `<strategy><s|h|w><dp|sp|em>[Px][a|i|ia][Ph|Lh|Pw|Lw][a|i|ia][Px]`.
 */
final class Token
{
    private const PATTERN = '/^(p|pw|f|a|dg|fl|ft|i|log|pr|d|)([shw])(dp|sp|em)(Px)?(ia|a|i)?(Ph|Lh|Pw|Lw)?(ia|a|i)?(Px)?$/D';

    private function __construct(
        public readonly string $name,
        public readonly Strategy $strategy,
        public readonly DpQualifier $qualifier,
        public readonly Kind $kind,
        public readonly Inverter $inverter,
        /** `''`, `'Ph'`, `'Lh'`, `'Pw'` or `'Lw'`. */
        public readonly string $inverterToken,
        public readonly bool $aspectRatio,
        public readonly bool $ignoreMultiWindow,
        /** Result in physical pixels. */
        public readonly bool $px,
    ) {
    }

    /** Null when the text is not an AppDimens name. */
    public static function tryParse(string $name): ?self
    {
        if (preg_match(self::PATTERN, $name, $m) !== 1) {
            return null;
        }
        $m += array_fill(0, 9, '');
        $strategy = Strategy::fromPrefix($m[1]);
        $qualifier = DpQualifier::from($m[2]);
        $inverter = Inverter::fromToken($qualifier, $m[6]);
        if ($strategy === null || $inverter === null || ($m[4] !== '' && $m[8] !== '') || ($m[5] !== '' && $m[7] !== '')) {
            return null;
        }
        $flags = $m[5] . $m[7];

        return new self(
            $name,
            $strategy,
            $qualifier,
            Kind::from($m[3]),
            $inverter,
            $m[6],
            str_contains($flags, 'a'),
            str_contains($flags, 'i'),
            $m[4] . $m[8] !== '',
        );
    }

    public static function parse(string $name): self
    {
        return self::tryParse($name) ?? throw new AppDimensException(sprintf('"%s" is not an AppDimens name (expected something like sdp, asdpa, hdpLw or sspPx).', $name));
    }

    /**
     * Name of the CSS custom property, without `--` (`sdpaLw` → `sdpLwa`), or null when CSS has none:
     * physical pixels, and text with an inverter.
     */
    public function cssName(): ?string
    {
        if ($this->px || ($this->kind !== Kind::DP && $this->inverterToken !== '')) {
            return null;
        }

        return $this->strategy->prefix() . $this->qualifier->value . $this->kind->value . $this->inverterToken
            . ($this->ignoreMultiWindow ? 'i' : '') . ($this->aspectRatio ? 'a' : '');
    }

    /** Factor for a screen, font scale and density included when the name asks for them. */
    public function factor(DimenMetrics $metrics): float
    {
        $factor = $this->strategy->factor($metrics, $this->qualifier, $this->inverter, $this->aspectRatio, $this->ignoreMultiWindow);
        if ($this->kind === Kind::SP) {
            $factor *= $metrics->fontScale;
        }

        return $this->px ? $factor * $metrics->density : $factor;
    }
}
