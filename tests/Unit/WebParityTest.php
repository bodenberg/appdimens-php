<?php

declare(strict_types=1);

namespace AppDimens\Tests\Unit;

use AppDimens\AppDimensException;
use AppDimens\Css\ClassCompiler;
use AppDimens\Css\Literals;
use AppDimens\Css\Stylesheet;
use AppDimens\Dimens;
use AppDimens\DimenMetrics;
use AppDimens\Strategy;
use PHPUnit\Framework\TestCase;

/** The same text as the Web library, recorded by tools/web-fixtures.mjs. */
final class WebParityTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function fixture(string $key): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../fixtures/web.json'), true, flags: JSON_THROW_ON_ERROR)[$key];
    }

    private static function attempt(callable $run): ?string
    {
        try {
            return $run();
        } catch (AppDimensException) {
            return null;
        }
    }

    public function testValues(): void
    {
        foreach (self::fixture('values') as $value => $expected) {
            // `sdpPxa`: a valid name of the family that has no CSS form. The Web library leaves it as it is.
            if (preg_match('/Px(a|i|ia)$/D', (string) $value) === 1) {
                $expected = null;
            }
            self::assertSame($expected, self::attempt(static fn (): string => Literals::value((string) $value)), (string) $value);
        }
    }

    public function testClassesAndAttributes(): void
    {
        $all = new ClassCompiler();
        foreach (self::fixture('classes') as $class => $expected) {
            $one = new ClassCompiler();
            $one->addClasses($class);
            $all->addClasses($class);
            self::assertSame($expected, $one->css(), $class);
        }
        self::assertSame(self::whole('allClasses'), $all->css());

        $all = new ClassCompiler();
        foreach (self::fixture('attributes') as $text => $expected) {
            $one = new ClassCompiler();
            self::assertSame($expected, self::attempt(static function () use ($one, $text): string {
                $one->addAttribute($text);

                return $one->css();
            }), $text);
            if ($expected !== null) {
                $all->addAttribute($text);
            }
        }
        self::assertSame(self::whole('allAttributes'), $all->css());
    }

    public function testStylesheetText(): void
    {
        $sheet = self::fixture('stylesheet');
        self::assertSame($sheet['result'], Literals::stylesheet($sheet['source']));
    }

    public function testFixedValues(): void
    {
        foreach (self::fixture('screens') as ['screen' => $s, 'css' => $css]) {
            $dimens = new Dimens(new DimenMetrics(
                $s['screenWidthDp'],
                $s['screenHeightDp'],
                $s['density'],
                $s['fontScale'] ?? 1.0,
                $s['smallestScreenWidthDp'] ?? null,
                multiWindow: $s['isInMultiWindowMode'] ?? false,
            ));
            $php = self::declarations(substr((new Stylesheet(Strategy::cases()))->fixed($dimens), 6, -2));
            $web = self::declarations($css);
            ksort($php);
            ksort($web);
            self::assertGreaterThan(800, count($web));
            self::assertSame($web, $php);
        }
    }

    /** @return array<string, string> */
    private static function declarations(string $css): array
    {
        $out = [];
        foreach (array_filter(explode(';', $css)) as $declaration) {
            [$name, $value] = explode(':', $declaration, 2);
            $out[$name] = $value;
        }

        return $out;
    }

    private static function whole(string $key): string
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../fixtures/web.json'), true, flags: JSON_THROW_ON_ERROR)[$key];
    }
}
