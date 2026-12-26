<?php

declare(strict_types=1);

namespace AppDimens\Tests\Laravel;

use AppDimens\Bridge\Laravel\AppDimensServiceProvider;
use AppDimens\Bridge\Laravel\CompileDimens;
use AppDimens\Css\Page;
use AppDimens\Custom\StrategyRegistry;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Orchestra\Testbench\TestCase;

final class LaravelTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [AppDimensServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('appdimens.strategies', ['scaled', 'auto']);
        $app['config']->set('appdimens.custom', ['strategies' => [['id' => 'brand', 'curve' => ['type' => 'power', 'exponent' => 0.8]]]]);
    }

    public function testBladeDirectives(): void
    {
        $head = Blade::render('<head>@appdimensStyles</head>');
        self::assertStringContainsString('<style id="appdimens">', $head);
        self::assertStringContainsString('--sdp:calc(min(100vw, 100vh) / 300)', $head);
        self::assertStringContainsString('--asdp:', $head);
        self::assertStringContainsString('--cdp-brand:', $head);
        self::assertStringContainsString('nonce="a&quot;b"', Blade::render('@appdimensStyles(\'a"b\')'));
        self::assertSame(
            '<p style="padding:calc(8 * var(--sdp)) calc(16 * var(--sdp));--x:&quot;a&quot;">',
            Blade::render('<p style="@dimens([\'padding\' => \'8sdp 16sdp\', \'--x\' => \'"a"\'])">'),
        );
    }

    public function testMiddlewareCompilesClasses(): void
    {
        Route::get('/page', static fn (): string => '<html><head><title>x</title></head><body><p class="p:16sdp fs@sw600:18pwssp">x</p></body></html>')->middleware(CompileDimens::class);
        Route::get('/length', static fn () => response('<head></head><p class="p:1sdp">')->header('Content-Length', '31'))->middleware(CompileDimens::class);
        $this->get('/length')->assertOk()->assertHeaderMissing('Content-Length');
        Route::get('/json', static fn (): array => ['html' => '</head><p class="p:16sdp">'])->middleware(CompileDimens::class);
        Vite::useCspNonce('n0nce');

        $page = $this->get('/page')->assertOk();
        $page->assertSee('.p\:16sdp{padding:calc(16 * var(--sdp))}', false);
        $page->assertSee('--pwssp:', false); // not in the configuration, brought by the class
        $page->assertSee('<style id="appdimens" nonce="n0nce">', false);
        self::assertSame(1, substr_count((string) $page->getContent(), '<style id="appdimens"'));
        $this->get('/json')->assertExactJson(['html' => '</head><p class="p:16sdp">']);
    }

    public function testMiddlewareKeepsStylesAlreadyThere(): void
    {
        Route::get('/page', static fn (): string => Blade::render('<html><head>@appdimensStyles</head><body class="m:4sdp"></body></html>'))->middleware(CompileDimens::class);
        $content = (string) $this->get('/page')->getContent();
        self::assertSame(1, substr_count($content, '<style id="appdimens"'));
        self::assertSame(1, substr_count($content, '<style id="appdimens-rules"'));
    }

    public function testServicesAndCache(): void
    {
        $page = $this->app->make(Page::class);
        self::assertSame($page, $this->app->make(Page::class));
        self::assertSame($page->custom, $this->app->make(StrategyRegistry::class));
        Cache::shouldReceive('store')->once()->with(null)->andReturnSelf();
        Cache::shouldReceive('rememberForever')->once()->andReturn('kept');
        $this->app->instance(\Illuminate\Contracts\Cache\Factory::class, Cache::getFacadeRoot());
        self::assertSame('kept', $page->variables());
    }

    public function testConfigurationCanBePublished(): void
    {
        $paths = AppDimensServiceProvider::pathsToPublish(AppDimensServiceProvider::class, 'appdimens-config');
        self::assertCount(1, $paths);
        self::assertFileExists((string) array_key_first($paths));
        self::assertSame(['scaled'], (require (string) array_key_first($paths))['strategies']);
    }
}
