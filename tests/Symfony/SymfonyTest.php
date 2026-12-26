<?php

declare(strict_types=1);

namespace AppDimens\Tests\Symfony;

use AppDimens\Css\Page;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;

final class SymfonyTest extends TestCase
{
    private TestKernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = new TestKernel('test', false);
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        (new Filesystem())->remove($this->kernel->getProjectDir());
    }

    public function testTwigAndClasses(): void
    {
        $response = $this->kernel->handle(Request::create('/page'));
        $html = (string) $response->getContent();
        self::assertSame(200, $response->getStatusCode(), $html);
        self::assertStringContainsString('style="padding:calc(8 * var(--sdp)) calc(16 * var(--sdp));font-size:calc(14 * var(--ssp))">calc(4 * var(--sdp))<', $html);
        self::assertStringContainsString('--asdp:', $html);
        self::assertStringContainsString('--cdp-brand:', $html);
        self::assertStringContainsString('.p\:16sdp{padding:calc(16 * var(--sdp))}', $html);
        self::assertSame(1, substr_count($html, '<style id="appdimens" nonce="n0nce">'));
        self::assertSame(1, substr_count($html, '<style id="appdimens-rules" nonce="n0nce">'));
    }

    public function testOnlyHtmlIsChanged(): void
    {
        self::assertSame(['html' => '</head><p class="p:16sdp">'], json_decode((string) $this->kernel->handle(Request::create('/json'))->getContent(), true));
    }

    public function testTheCacheKeepsTheSameCss(): void
    {
        $page = $this->kernel->getContainer()->get(Page::class);
        self::assertInstanceOf(Page::class, $page);
        $first = $page->variables();
        $this->kernel->shutdown();
        $this->kernel->boot();
        $again = $this->kernel->getContainer()->get(Page::class);
        self::assertInstanceOf(Page::class, $again);
        self::assertNotSame($page, $again);
        self::assertSame($first, $again->variables());
    }
}
