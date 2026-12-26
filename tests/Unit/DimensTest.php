<?php

declare(strict_types=1);

namespace AppDimens\Tests\Unit;

use AppDimens\AppDimensException;
use AppDimens\Css\ClientHints;
use AppDimens\Custom\ScalingStrategy;
use AppDimens\Custom\StrategyRegistry;
use AppDimens\Dimens;
use AppDimens\DimenMetrics;
use AppDimens\Resize;
use AppDimens\UiModeType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DimensTest extends TestCase
{
    private static function phone(): Dimens
    {
        return new Dimens(new DimenMetrics(411, 914, 2.625, 1.2));
    }

    public function testNames(): void
    {
        $d = self::phone();
        self::assertEqualsWithDelta(16 * 411 / 300, $d->sdp(16), 1e-12);
        self::assertEqualsWithDelta(16 * 411 / 300 * 2.625, $d->sdpPx(16), 1e-12);
        self::assertEqualsWithDelta(16 * 411 / 300 * 1.2, $d->ssp(16), 1e-12);
        self::assertEqualsWithDelta(16 * 411 / 300, $d->sem(16), 1e-12);
        self::assertSame($d->sdp(16), $d->dimen('16sdp'));
        self::assertSame($d->hdpLw(4.5), $d->dimen(' 4.5hdpLw '));
        self::assertSame(12.0, $d->dimen(12));
        self::assertEqualsWithDelta(12 / 2.625, $d->dimen('12px'), 1e-12);
        self::assertEqualsWithDelta(41.1, $d->dimen('10spaceW'), 1e-12);
        self::assertSame('21.92px auto 5px', $d->css('16sdp auto 5px'));
    }

    public function testTheReferenceScreenChangesNothing(): void
    {
        $d = new Dimens();
        foreach (['sdp', 'psdp', 'pwsdp', 'fsdp', 'asdp', 'ftsdp', 'flsdp', 'isdp', 'logsdp', 'dsdp', 'ssp', 'sem'] as $name) {
            self::assertEqualsWithDelta($name === 'fsdp' ? $d->fsdp(1) : 1.0, $d->factor($name), 1e-9, $name);
        }
    }

    /** @return iterable<array{callable(Dimens): mixed}> */
    public static function mistakes(): iterable
    {
        yield [static fn (Dimens $d) => $d->sdq(16)];
        yield [static fn (Dimens $d) => $d->sdp()];
        yield [static fn (Dimens $d) => $d->sdp('16')];
        yield [static fn (Dimens $d) => $d->dimen('16sdp; x')];
        yield [static fn (Dimens $d) => $d->dimen("16sdp\n\n;")];
        yield [static fn (Dimens $d) => $d->cdp(16, 'missing')];
    }

    #[DataProvider('mistakes')]
    public function testMistakesAreReported(callable $call): void
    {
        $this->expectException(AppDimensException::class);
        $call(self::phone());
    }

    public function testOneScreenDoesNotChangeAnother(): void
    {
        $a = self::phone();
        $before = $a->sdp(16);
        $b = new Dimens(new DimenMetrics(1920, 1080));
        $b->strategies->setDefault(ScalingStrategy::formula('base * 3'));
        self::assertEqualsWithDelta(16 * 1080 / 300, $b->sdp(16), 1e-9);
        self::assertSame($before, $a->sdp(16));
        self::assertSame(48.0, $b->cdp(16));
        self::assertEqualsWithDelta($a->sdp(16), $a->cdp(16), 1e-9);
    }

    public function testOddMeasuresNeverGiveOddResults(): void
    {
        foreach ([0.0, -5.0, NAN, INF, -INF] as $bad) {
            $d = new Dimens(new DimenMetrics($bad, $bad, $bad, $bad, $bad, dpi: $bad));
            foreach (['sdp', 'asdpa', 'logsspia', 'dgsdp', 'ftsdpa', 'pwhdpLwPx'] as $name) {
                self::assertTrue(is_finite($d->factor($name)), $name);
            }
            self::assertTrue(is_finite($d->cdp(16)));
        }
    }

    public function testCustomByCodeAndJson(): void
    {
        $registry = new StrategyRegistry();
        $registry->add(ScalingStrategy::factorFrom('code', static fn (DimenMetrics $m): float => $m->smallestWidth >= 600 ? 1.5 : 1.0));
        $registry->load('{"id":"json","curve":{"type":"power","exponent":0.5}}');
        $d = new Dimens(new DimenMetrics(800, 1200), $registry);
        self::assertSame(24.0, $d->cdp(16, 'code'));
        self::assertEqualsWithDelta(16 * sqrt(800 / 300), $d->cdp(16, 'json'), 1e-9);
        self::assertSame($d->cdp(16, 'json'), $d->dimen('16cdp-json'));
        self::assertSame(32.0, $d->cdp(16, ScalingStrategy::formula('base * (tablet ? 2 : 1)')));
    }

    public function testResize(): void
    {
        $calls = 0;
        $size = Resize::text('hello', 100, 20, static function (string $text, float $size) use (&$calls): array {
            $calls++;

            return [strlen($text) * $size * 0.6, $size * 1.2];
        });
        self::assertSame(16.5, $size);
        self::assertLessThanOrEqual(8, $calls);
        self::assertSame(8.0, Resize::text('a very long line of text', 1, 1, static fn (string $t, float $s): array => [$s, $s]));
    }

    public function testClientHints(): void
    {
        $m = ClientHints::metrics(['HTTP_SEC_CH_VIEWPORT_WIDTH' => '411', 'HTTP_SEC_CH_VIEWPORT_HEIGHT' => '"914"', 'HTTP_SEC_CH_DPR' => '2.625']);
        self::assertNotNull($m);
        self::assertSame([411.0, 914.0, 2.625], [$m->width, $m->height, $m->density]);
        foreach (['-1', '0', '1e9', '99999999', '12<script>', "411\n\n", ''] as $bad) {
            $m = ClientHints::metrics(['sec-ch-viewport-width' => $bad, 'sec-ch-viewport-height' => '914']);
            self::assertSame($bad === "411\n\n" ? 411.0 : null, $m?->width, $bad);
        }
        self::assertSame(UiModeType::TELEVISION, ClientHints::uiMode('Mozilla/5.0 (SMART-TV; Tizen 8.0) TV'));
        self::assertSame(UiModeType::NORMAL, ClientHints::uiMode(''));
    }
}
