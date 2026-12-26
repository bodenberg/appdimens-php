<?php

declare(strict_types=1);

namespace AppDimens\Tests\Unit;

use AppDimens\AppDimensException;
use AppDimens\Css\Page;
use AppDimens\Strategy;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    private const HTML = '<html><HEAD><title>x</title></HEAD><body class="p:16sdp fs:14pwssp">x</body></html>';

    public function testInject(): void
    {
        $html = (new Page())->inject(self::HTML, 'a"b');
        self::assertStringContainsString('<style id="appdimens" nonce="a&quot;b">', $html);
        self::assertStringContainsString("</style>\n</HEAD>", $html);
        self::assertStringContainsString('--pwssp:', $html);
        self::assertStringContainsString('.p\:16sdp{padding:calc(16 * var(--sdp))}', $html);
        self::assertSame('<p class="p:16sdp">', (new Page())->inject('<p class="p:16sdp">'));
        $plain = (new Page())->inject('<head></head><p class="text-lg 16px">');
        self::assertStringNotContainsString('appdimens-rules', $plain);
    }

    public function testEveryNameIsNoticed(): void
    {
        // rules() looks for a name before it reads the page: it must see all of them.
        foreach (['p', 'pw', 'f', 'a', 'dg', 'fl', 'ft', 'i', 'log', 'pr', 'd', ''] as $prefix) {
            self::assertNotSame('', (new Page())->rules("<p class=\"p:16{$prefix}hdpLwia\">"), $prefix);
        }
        self::assertNotSame('', (new Page())->rules('<p class="p:16cdp-brand">'));
        self::assertNotSame('', (new Page())->rules('<p data-dimen="width:50%">'));
    }

    public function testCustomStrategies(): void
    {
        $page = Page::fromConfig(['strategies' => ['auto'], 'custom' => ['default' => 'brand', 'strategies' => [['id' => 'brand', 'curve' => ['type' => 'constant', 'factor' => 1.1]]]]]);
        self::assertStringContainsString('--cdp-brand:1.1px', $page->variables());
        self::assertStringContainsString('--cdp:1.1px', $page->variables());
        self::assertStringNotContainsString('--sdp:', $page->variables());
        self::assertStringNotContainsString('--cdp', str_replace('var(--cdp', '', $page->rules('<p class="p:4cdp-brand m:4cdp">'))); // already in variables()
        self::assertStringContainsString('/* appdimens: ', $page->rules('<p class="p:4cdp-nope">'));
        self::assertStringContainsString('--cdp:', (new Page())->rules('<p class="p:4cdp">')); // the built-in default
    }

    public function testCache(): void
    {
        $kept = [];
        $made = 0;
        $cache = static function (string $key, \Closure $make) use (&$kept, &$made): string {
            return $kept[$key] ??= (static function () use ($make, &$made): string {
                $made++;

                return $make();
            })();
        };
        foreach ([1, 2] as $request) {
            $page = new Page([Strategy::POWER], cache: $cache);
            $page->variables();
            $page->rules('<p class="p:1asdp m:1logsdp">');
            $page->rules('<p class="m:2logsdp p:2asdp">');
        }
        self::assertSame(2, $made);
        self::assertSame((new Page([Strategy::POWER]))->variables(), $page->variables());
        (new Page([Strategy::AUTO], cache: $cache))->variables();
        self::assertSame(3, $made);
    }

    public function testConfigurationMistakes(): void
    {
        foreach ([['strategies' => ['nope']], ['custom' => '/missing/file.json'], ['custom' => '{']] as $config) {
            try {
                Page::fromConfig($config);
                self::fail('accepted ' . json_encode($config));
            } catch (AppDimensException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }
}
