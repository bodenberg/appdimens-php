<?php

declare(strict_types=1);

namespace AppDimens\Css;

use AppDimens\AppDimensException;
use AppDimens\Custom\ScalingStrategy;
use AppDimens\Custom\StrategyRegistry;
use AppDimens\Dimens;
use AppDimens\DimenMetrics;
use AppDimens\DpQualifier;
use AppDimens\Kind;
use AppDimens\Strategy;
use AppDimens\Token;

/**
 * The CSS custom properties behind `calc(16 * var(--sdp))`, with the names of the Web library.
 *
 * ```php
 * $sheet = new Stylesheet([Strategy::SCALED, Strategy::AUTO]);
 * echo '<style>', $sheet->responsive(), '</style>'; // follows the window, no JavaScript
 * ```
 *
 * The page may also load the Web library: its values replace these ones as soon as it starts.
 */
final class Stylesheet
{
    private const INVERTERS = ['s' => ['Ph', 'Lh', 'Pw', 'Lw'], 'h' => ['Lw', 'Pw'], 'w' => ['Lh', 'Ph']];
    private const FLAGS = ['', 'a', 'i', 'ia'];
    private const RESOLUTIONS = ['1.25', '1.5', '2', '2.5', '3', '4'];

    /** @var array<string, true>|null */
    private ?array $only = null;

    /**
     * @param list<Strategy> $strategies built-in strategies to include
     * @param StrategyRegistry|null $custom custom strategies to include (`--cdp-<id>`, `--csp-<id>`, `--cdp`, `--csp`)
     */
    public function __construct(
        private readonly array $strategies = [Strategy::SCALED],
        private readonly ?StrategyRegistry $custom = null,
    ) {
    }

    /**
     * Smallest stylesheet for some CSS or literals: only the names they use, whatever their strategy.
     */
    public static function forCss(string $css, ?StrategyRegistry $custom = null): self
    {
        // Both forms: 16sdp and var(--sdp).
        preg_match_all('/var\(\s*--([A-Za-z0-9_-]+)/', $css, $m);
        $names = array_flip([...Literals::names($css), ...$m[1]]);
        $strategies = [];
        $only = [];
        foreach (array_keys($names) as $name) {
            $name = (string) $name;
            $token = Token::tryParse($name);
            if ($token !== null && $token->cssName() !== null) {
                $strategies[$token->strategy->value] = $token->strategy;
                $only[$token->cssName()] = true;
            } elseif (preg_match('/^c[ds]p(-|$)/', $name) === 1) {
                $only[$name] = true;
            }
        }
        $sheet = new self(array_values($strategies), $custom);
        $sheet->only = $only;

        return $sheet;
    }

    /**
     * Values that follow the window with CSS alone. Exact for scaled, percent, fluid, fit, fill, interpolated, perimeter
     * and diagonal, and within 0.1 % for power, auto, logarithmic and most custom strategies.
     *
     * What CSS cannot know is left out: the `a` (aspect ratio) names equal the plain ones, `i` (multi-window) has no
     * effect, and text ignores the font size set in the browser.
     *
     * @throws AppDimensException when a custom strategy needs JavaScript; the message says why
     */
    public function responsive(): string
    {
        $css = '';
        foreach ($this->strategies as $strategy) {
            $css .= $this->builtIn($strategy);
        }
        foreach ($this->customNames() as [$names, $strategy]) {
            foreach (CustomCss::values($strategy) as ['media' => $media, 'value' => $value]) {
                $css .= self::block($media, array_fill_keys($names, $value));
            }
        }

        return $css;
    }

    /**
     * Fixed values for one known screen, with nothing left out. For a kiosk, a screenshot or a PDF made from HTML; on a
     * normal page they would not follow the window.
     */
    public function fixed(Dimens $dimens, string $selector = ':root'): string
    {
        $m = $dimens->metrics;
        $values = [];
        if ($this->only === null) {
            $values = [
                'ad-w' => Number::px($m->width), 'ad-h' => Number::px($m->height), 'ad-sw' => Number::px($m->smallestWidth),
                'ad-density' => Number::text($m->density), 'ad-dpi' => Number::text($m->density * 160.0), 'ad-font-scale' => Number::text($m->fontScale),
                'ad-landscape' => $m->landscape ? '1' : '0', 'ad-multi-window' => $m->multiWindow ? '1' : '0',
            ];
        }
        foreach ($this->strategies as $strategy) {
            foreach ($this->tokens($strategy) as $name => $token) {
                $values[$name] = Number::px($token->factor($m));
            }
        }
        foreach ($this->customNames() as [$names, $strategy]) {
            if ($strategy->dependsOnValue) {
                throw new AppDimensException(sprintf('the custom strategy "%s" is not "value × factor", so CSS variables cannot hold it: calculate each value with Dimens::cdp()', $strategy->id));
            }
            foreach ($names as $name) {
                $resolved = $strategy->resolve($m);
                $values[$name] = Number::px(str_starts_with($name, 'csp') ? $resolved->sp(1.0) : $resolved->dp(1.0));
            }
        }

        return self::block('', $values, $selector);
    }

    /** @return iterable<array{non-empty-list<string>, ScalingStrategy}> */
    private function customNames(): iterable
    {
        if ($this->custom === null) {
            return;
        }
        $all = [];
        if ($this->only === null) {
            $all[] = ['', $this->custom->pick(null)];
            foreach ($this->custom->all() as $strategy) {
                $all[] = ['-' . $strategy->cssName(), $strategy];
            }
        } else {
            $byName = [];
            foreach ($this->custom->all() as $strategy) {
                $byName[$strategy->cssName()] = $strategy;
            }
            foreach (array_unique(array_map(static fn (int|string $name): string => substr((string) $name, 3), array_filter(array_keys($this->only), static fn (int|string $name): bool => preg_match('/^c[ds]p(-|$)/', (string) $name) === 1))) as $suffix) {
                $id = substr($suffix, 1);
                $all[] = [$suffix, $suffix === '' ? $this->custom->pick(null) : $byName[$id] ?? $this->custom->get($id)];
            }
        }
        foreach ($all as [$suffix, $strategy]) {
            $names = array_values(array_filter(['cdp' . $suffix, 'csp' . $suffix], fn (string $name): bool => $this->only === null || isset($this->only[$name])));
            if ($names !== []) {
                yield [$names, $strategy];
            }
        }
    }

    /** @return array<string, Token> names of a strategy that CSS has, in the order of the Web library */
    private function tokens(Strategy $strategy): array
    {
        $tokens = [];
        foreach (self::INVERTERS as $axis => $inverters) {
            foreach (self::FLAGS as $flags) {
                foreach (Kind::cases() as $kind) {
                    $tokens[] = $axis . $kind->value . $flags;
                }
            }
        }
        foreach (self::INVERTERS as $axis => $inverters) {
            foreach ($inverters as $inverter) {
                foreach (self::FLAGS as $flags) {
                    $tokens[] = $axis . 'dp' . $inverter . $flags;
                }
            }
        }
        $out = [];
        foreach ($tokens as $name) {
            $name = $strategy->prefix() . $name;
            if ($this->only === null || isset($this->only[$name])) {
                $out[$name] = Token::parse($name);
            }
        }

        return $out;
    }

    private function builtIn(Strategy $strategy): string
    {
        $tokens = $this->tokens($strategy);
        if ($tokens === []) {
            return '';
        }
        if ($strategy === Strategy::DENSITY) {
            $css = self::block('', array_fill_keys(array_keys($tokens), '1px'));
            foreach (self::RESOLUTIONS as $density) {
                $css .= self::block("(min-resolution: {$density}dppx)", array_fill_keys(array_keys($tokens), $density . 'px'));
            }

            return $css;
        }

        $css = '';
        $value = static fn (DpQualifier $side): string => self::formula($strategy, $side);
        if (in_array($strategy, [Strategy::POWER, Strategy::AUTO, Strategy::LOGARITHMIC], true)) {
            // One helper variable per side keeps the media queries short.
            $sides = [];
            foreach ($tokens as $token) {
                foreach ([$token->qualifier, $token->inverter->apply($token->qualifier, true), $token->inverter->apply($token->qualifier, false)] as $side) {
                    $sides[$side->value] = $side;
                }
            }
            $lines = Piecewise::fit(static fn (float $d): float => $strategy->factor(new DimenMetrics($d, $d)), $strategy === Strategy::AUTO ? [480.0] : []);
            foreach ($sides as $side) {
                foreach ($lines as $i => $line) {
                    $css .= self::block(
                        $i === 0 ? '' : Length::atLeast($side, $line['from']),
                        ['ad-' . $strategy->prefix() . $side->value => Length::line(Length::of($side), $line['offset'], $line['slope'])],
                    );
                }
            }
            $value = static fn (DpQualifier $side): string => 'var(--ad-' . $strategy->prefix() . $side->value . ')';
        }

        $base = [];
        $changed = ['portrait' => [], 'landscape' => []];
        foreach ($tokens as $name => $token) {
            $base[$name] = $value($token->qualifier);
            foreach ($strategy->ignoresAxis() ? [] : ['portrait' => false, 'landscape' => true] as $orientation => $landscape) {
                $side = $token->inverter->apply($token->qualifier, $landscape);
                if ($side !== $token->qualifier) {
                    $changed[$orientation][$name] = $value($side);
                }
            }
        }
        $css .= self::block('', $base);
        foreach ($changed as $orientation => $values) {
            $css .= self::block("(orientation: $orientation)", $values);
        }

        return $strategy === Strategy::DIAGONAL ? "@supports (width: hypot(1px, 1px)) {\n$css}\n" : $css;
    }

    /** Same text as the stylesheets of the Web library. */
    private static function formula(Strategy $strategy, DpQualifier $side): string
    {
        $d = Length::of($side);

        return match ($strategy) {
            Strategy::FLUID => "clamp(0.8px, 0.8px + ($d - 320px) * 0.000892857, 1.2px)",
            Strategy::INTERPOLATED => "calc(0.5px + $d / 600)",
            Strategy::DIAGONAL => 'calc(hypot(100vw, 100vh) / 611.6305)',
            Strategy::PERIMETER => 'calc((100vw + 100vh) / 833)',
            Strategy::FILL => 'max(min(100vw, 100vh) / 300, max(100vw, 100vh) / 533)',
            Strategy::FIT => 'min(min(100vw, 100vh) / 300, max(100vw, 100vh) / 533)',
            default => "calc($d / 300)",
        };
    }

    /** @param array<string, string> $values */
    private static function block(string $media, array $values, string $selector = ':root'): string
    {
        if ($values === []) {
            return '';
        }
        $body = '';
        foreach ($values as $name => $value) {
            $body .= "--$name:$value;";
        }
        $rule = $selector . '{' . rtrim($body, ';') . '}';

        return ($media === '' ? $rule : "@media $media{{$rule}}") . "\n";
    }
}
