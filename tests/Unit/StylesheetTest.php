<?php

declare(strict_types=1);

namespace AppDimens\Tests\Unit;

use AppDimens\AppDimensException;
use AppDimens\Css\ClassCompiler;
use AppDimens\Css\Literals;
use AppDimens\Css\Number;
use AppDimens\Css\Page;
use AppDimens\Css\Stylesheet;
use AppDimens\Custom\ScalingStrategy;
use AppDimens\Custom\StrategyRegistry;
use AppDimens\DimenMetrics;
use AppDimens\Strategy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StylesheetTest extends TestCase
{
    public function testCurvesStayWithinTheTolerance(): void
    {
        foreach ([Strategy::POWER, Strategy::AUTO, Strategy::LOGARITHMIC] as $strategy) {
            $css = Stylesheet::forCss("1{$strategy->prefix()}sdp")->responsive();
            self::assertClose($css, '--ad-' . $strategy->prefix() . 's', static fn (float $d): float => $strategy->factor(new DimenMetrics($d, $d)));
        }
        foreach (['clamp(0.9, axis / 333.3, 1.777)', 'min(ratio, 1.3 + log2(ratio) * 0.2)', 'sw > 487.7 ? ratio * 0.8 : ratio'] as $i => $curve) {
            $registry = new StrategyRegistry();
            $registry->load(['id' => "c$i", 'curve' => ['type' => 'expression', 'expression' => $curve]]);
            self::assertClose(Stylesheet::forCss("1cdp-c$i", $registry)->responsive(), "--cdp-c$i", static fn (float $d): float => $registry->get("c$i")->resolve(new DimenMetrics($d, $d))->factor);
        }
    }

    /** Reads the pieces back from the CSS text, so that rounding there counts too. */
    private static function assertClose(string $css, string $name, \Closure $factor): void
    {
        $lines = [];
        foreach (explode("\n", trim($css)) as $rule) {
            if (preg_match('~' . $name . ':(?:calc\()?(-?[\d.]+)px(?: ([+-]) min\(100vw, 100vh\) (?:\* ([\d.]+)|/ ([\d.]+)))?~', $rule, $m) === 1) {
                $slope = isset($m[4]) ? 1 / (float) $m[4] : (float) ($m[3] ?? 0);
                $lines[] = [(float) (preg_match('/min-width: ([\d.]+)px/', $rule, $at) === 1 ? $at[1] : 0), (float) $m[1], ($m[2] ?? '+') === '-' ? -$slope : $slope];
            } elseif (preg_match('~' . $name . ':calc\(min\(100vw, 100vh\) (?:\* ([\d.]+)|/ ([\d.]+))\)~', $rule, $m) === 1) {
                $lines[] = [(float) (preg_match('/min-width: ([\d.]+)px/', $rule, $at) === 1 ? $at[1] : 0), 0.0, isset($m[2]) ? 1 / (float) $m[2] : (float) $m[1]];
            } elseif (str_contains($rule, "$name:")) {
                self::fail("unexpected form: $rule");
            }
        }
        self::assertNotSame([], $lines, $css);
        self::assertLessThan(32, count($lines));
        for ($d = 100.0; $d <= 7680.0; $d += 1.37) {
            [$from, $offset, $slope] = $lines[0];
            foreach ($lines as $line) {
                [$from, $offset, $slope] = $line[0] <= $d ? $line : [$from, $offset, $slope];
            }
            self::assertEqualsWithDelta(1.0, ($offset + $slope * $d) / $factor($d), 0.001, "$name at $d");
        }
    }

    public function testJumpsFallWhereTheRuleSays(): void
    {
        $registry = new StrategyRegistry();
        $registry->load('{"id":"jump","rules":[{"when":{"smallestWidth":{"min":700}},"set":{"multiplier":1.5}}]}');
        $css = Stylesheet::forCss('16cdp-jump', $registry)->responsive();
        self::assertSame(1, substr_count($css, '@media'), $css);
        self::assertStringContainsString('(min-width: 700px) and (min-height: 700px)', $css);
        self::assertStringNotContainsString('--sdp', $css);
        self::assertStringNotContainsString('--csp', $css);

        // The strict sign keeps 700 itself outside.
        $registry->load('{"id":"strict","axis":"width","curve":{"type":"expression","expression":"width > 700 ? 2 : 1"}}');
        self::assertSame(1, substr_count(Stylesheet::forCss('16cdp-strict', $registry)->responsive(), '@media'));
    }

    public function testOnlyWhatIsUsed(): void
    {
        self::assertSame("--sdp:calc(min(100vw, 100vh) / 300)", substr(Stylesheet::forCss('.a{margin:8sdp;width:16px}')->responsive(), 6, -2));
        self::assertSame('', Stylesheet::forCss('.a{width:16px}')->responsive());
        self::assertStringContainsString('--pwssp:', Stylesheet::forCss('var( --pwssp )')->responsive());
    }

    /** @return iterable<string, array{ScalingStrategy, string}> */
    public static function impossible(): iterable
    {
        yield 'code' => [ScalingStrategy::factorFrom('x', static fn (DimenMetrics $m): float => 2.0), 'PHP code'];
        yield 'value clamp' => [ScalingStrategy::define(['id' => 'x', 'valueClamp' => ['max' => 20]]), 'not "value × factor"'];
        yield 'two sides' => [ScalingStrategy::formula('base * width * height / 160000', 'x'), 'width and height at the same time'];
        yield 'not finite' => [ScalingStrategy::formula('base * ln(300 - sw)', 'x'), 'not finite'];
        yield 'density' => [ScalingStrategy::formula('base * density', 'x'), 'density'];
    }

    #[DataProvider('impossible')]
    public function testStrategiesThatCssCannotExpress(ScalingStrategy $strategy, string $reason): void
    {
        $registry = new StrategyRegistry();
        $registry->add($strategy);
        $page = new Page([Strategy::SCALED], $registry);
        self::assertStringContainsString('--sdp:', $page->variables()); // the page goes on, with a comment
        self::assertMatchesRegularExpression('~/\* appdimens: [^*]*' . preg_quote($reason, '~') . '[^*]*\*/~u', $page->variables());
        $this->expectException(AppDimensException::class);
        $this->expectExceptionMessage($reason);
        Stylesheet::forCss('1cdp-x', $registry)->responsive();
    }

    public function testNumbersIgnoreTheLocaleAndIni(): void
    {
        $previous = [setlocale(LC_ALL, '0'), ini_set('precision', '4'), ini_set('serialize_precision', '4')];
        setlocale(LC_ALL, 'pt_BR.UTF-8', 'de_DE.UTF-8', 'C');
        try {
            self::assertSame(['0.1', '1234567.125', '0.00001', '-3', '0', '0.30000000000000004'], array_map(Number::text(...), [0.1, 1234567.125, 1e-5, -3.0, -0.0, 0.1 + 0.2]));
        } finally {
            setlocale(LC_ALL, (string) $previous[0]);
            ini_set('precision', (string) $previous[1]);
            ini_set('serialize_precision', (string) $previous[2]);
        }
    }

    public function testStyleAttribute(): void
    {
        self::assertSame('padding:calc(8 * var(--sdp));line-height:1.5;--gap:calc(4 * var(--sdp))', Literals::style(['padding' => '8sdp', 'lineHeight' => 1.5, 'color' => null, '--gap' => '4sdp']));
    }

    /** @return iterable<array{array<string, string>}> */
    public static function injections(): iterable
    {
        yield [['color' => 'red;background:url(//evil)']];
        yield [['color' => 'red}body{display:none']];
        yield [['color:red;x' => '1px']];
        yield [['color' => '</style><script>']];
        yield [['color' => 'red/*']];
        yield [['color' => 'red\\']];
        yield [["color\n" => 'red']];
    }

    /** @param array<string, string> $style */
    #[DataProvider('injections')]
    public function testStylesCannotLeaveTheDeclaration(array $style): void
    {
        $this->expectException(AppDimensException::class);
        Literals::style($style);
    }

    public function testHostileHtmlStaysInsideTheRules(): void
    {
        $compiler = new ClassCompiler();
        $compiler->addHtml('<p class="p:16sdp;x} p:16sdp</style> p:url(x)16sdp{"><p data-dimen="p: 1sdp } body{"><p data-dimen="p: 8sdp&quot;]{}">'
            . "<p class='m:4sdp\\' data-dimen='&lt;/style&gt;: 8sdp'><p class='gap:4sdp&lt;b&gt;'>");
        $css = $compiler->css();
        self::assertStringNotContainsString('</', $css);
        self::assertSame(substr_count($css, '{'), substr_count($css, '}'));
        self::assertStringNotContainsString('body{', $css);
    }
}
