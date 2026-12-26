<?php

declare(strict_types=1);

namespace AppDimens\Bridge\Laravel;

use AppDimens\Css\Page;
use AppDimens\Custom\StrategyRegistry;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;

/**
 * Laravel integration, found by package discovery.
 *
 * Blade: `@appdimensStyles` in the head and `style="@dimens(['padding' => '8sdp 16sdp'])"`. For classes such as
 * `p:16sdp`, add the {@see CompileDimens} middleware, which makes `@appdimensStyles` unnecessary.
 */
final class AppDimensServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__ . '/../../../resources/laravel/appdimens.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'appdimens');
        $this->app->singleton(Page::class, static function (Application $app): Page {
            /** @var array{strategies?: list<string>, custom?: string|array<mixed>|null, cache?: string|false|null} $config */
            $config = $app->make(Repository::class)->get('appdimens', []);
            $store = $config['cache'] ?? null;

            return Page::fromConfig($config, $store === false ? null : static fn (string $key, \Closure $make): string => $app->make(CacheFactory::class)->store($store)->rememberForever($key, $make));
        });
        $this->app->bind(StrategyRegistry::class, static fn (Application $app): StrategyRegistry => $app->make(Page::class)->custom);
    }

    public function boot(): void
    {
        $this->publishes([self::CONFIG => $this->app->configPath('appdimens.php')], 'appdimens-config');
        $this->callAfterResolving('blade.compiler', static function (BladeCompiler $blade): void {
            $blade->directive('appdimensStyles', static fn (string $nonce): string => '<?php echo app(\\' . Page::class . '::class)->styles(' . $nonce . '); ?>');
            $blade->directive('dimens', static fn (string $style): string => '<?php echo e(\\AppDimens\\Css\\Literals::style(' . $style . ')); ?>');
        });
    }
}
