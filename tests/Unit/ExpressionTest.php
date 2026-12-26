<?php

declare(strict_types=1);

namespace AppDimens\Tests\Unit;

use AppDimens\AppDimensException;
use AppDimens\Custom\Document;
use AppDimens\Custom\Expression;
use AppDimens\Custom\ScalingStrategy;
use AppDimens\Custom\StrategyRegistry;
use AppDimens\DimenMetrics;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Formulas may come from a settings page or a file, so they are data: never PHP, and always with an end. */
final class ExpressionTest extends TestCase
{
    /** @return iterable<array{string}> */
    public static function rejected(): iterable
    {
        yield ['system("id")'];
        yield ['base; phpinfo()'];
        yield ['$_SERVER'];
        yield ['base * `id`'];
        yield ['constant(base)'];
        yield [''];
        yield ['base *'];
        yield [str_repeat('(', 5000) . 'base' . str_repeat(')', 5000)];
        yield [str_repeat('-', 9000) . 'base'];
        yield [str_repeat('2 ^ ', 2400) . 'base'];
        yield ['base' . str_repeat(' + 1', 5000)];
    }

    #[DataProvider('rejected')]
    public function testRejected(string $formula): void
    {
        $this->expectException(AppDimensException::class);
        Expression::parse($formula);
    }

    public function testMeaning(): void
    {
        $value = static fn (string $f): float => ScalingStrategy::formula($f)->resolve(new DimenMetrics(600, 960))->dp(10.0);
        self::assertSame(20.0, $value('base * (tablet ? 2 : 1)'));
        self::assertSame(12.0, $value('min(base * sw / 300, 12)'));
        // Not an error in the formula, by the shared specification: the result says it.
        self::assertInfinite($value('base / 0'));
        self::assertNan($value('base * ln(0 - 1)'));
    }

    public function testDocumentsAreAllOrNothing(): void
    {
        $registry = new StrategyRegistry();
        try {
            $registry->load('{"strategies":[{"id":"good"},{"id":"bad","curve":"nope"}]}');
            self::fail('accepted');
        } catch (AppDimensException $e) {
            self::assertStringContainsString('bad.curve', $e->getMessage());
        }
        self::assertSame([], $registry->all());
    }

    public function testCyclesAreReported(): void
    {
        $this->expectException(AppDimensException::class);
        Document::parse('{"strategies":[{"id":"a","extends":"b"},{"id":"b","extends":"a"}]}');
    }

    public function testRoundTrip(): void
    {
        $registry = new StrategyRegistry();
        $registry->load((string) file_get_contents(__DIR__ . '/../browser/strategies.json'));
        $again = new StrategyRegistry();
        $again->load($registry->toJson());
        self::assertSame($registry->toJson(), $again->toJson());
        foreach ($registry->all() as $id => $strategy) {
            foreach ([[411, 914], [800, 600]] as [$w, $h]) {
                $m = new DimenMetrics($w, $h);
                self::assertSame($strategy->resolve($m)->factor, $again->get($id)->resolve($m)->factor, $id);
            }
        }
    }
}
