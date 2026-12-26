<?php

declare(strict_types=1);

namespace AppDimens\Tests\Unit;

use AppDimens\Dimens;
use AppDimens\DimenMetrics;
use AppDimens\Strategy;
use PHPUnit\Framework\TestCase;

/** The example application, asked for its page the way a web server would. */
final class GalleryTest extends TestCase
{
    /** @param array<string, mixed> $query */
    private static function get(array $query): string
    {
        $_GET = $query;
        ob_start();
        try {
            (static function (): void {
                require __DIR__ . '/../../examples/gallery/index.php';
            })();
        } finally {
            $html = (string) ob_get_clean();
            $_GET = [];
        }

        return $html;
    }

    public function testShowsEveryStrategyForTheChosenScreen(): void
    {
        $html = self::get(['screen' => 'tablet', 'rotate' => 'on', 'font' => '1.5']);
        self::assertStringContainsString('1280 × 800 dp, density 2, landscape', $html);
        $dimens = new Dimens(new DimenMetrics(1280, 800, 2.0, 1.5));
        foreach (Strategy::cases() as $strategy) {
            $p = $strategy->prefix();
            self::assertStringContainsString("--{$p}sdp:", $html);
            self::assertMatchesRegularExpression(
                sprintf('~data-test="%s">.*>%s</td>.*>%s</td></tr>~', $strategy->value, number_format($dimens->dimen("16{$p}sdp"), 2), number_format($dimens->dimen("16{$p}sdpPx"), 2)),
                $html,
            );
        }
        foreach (['brand', 'headline', 'formula', 'steps'] as $id) {
            self::assertStringContainsString("data-test=\"custom-$id\"", $html);
        }
        self::assertStringNotContainsString('/* appdimens:', $html); // nothing was refused
    }

    public function testStrangeInputFallsBack(): void
    {
        $html = self::get(['screen' => ['"><script>'], 'font' => '1e99<script>', 'rotate' => ['x']]);
        self::assertStringContainsString('914 × 411 dp', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertSame(self::get(['font' => '99']), self::get(['font' => '2']));
    }
}
