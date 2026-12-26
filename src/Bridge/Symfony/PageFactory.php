<?php

declare(strict_types=1);

namespace AppDimens\Bridge\Symfony;

use AppDimens\Css\Page;
use AppDimens\Custom\StrategyRegistry;
use Symfony\Contracts\Cache\CacheInterface;

/** @internal */
final class PageFactory
{
    /** @param array{strategies?: list<string>, custom?: string|null} $config */
    public static function create(array $config, ?CacheInterface $cache): Page
    {
        return Page::fromConfig($config, $cache === null ? null : static fn (string $key, \Closure $make): string => $cache->get($key, static fn (): string => $make()));
    }

    public static function registry(Page $page): StrategyRegistry
    {
        return $page->custom;
    }
}
