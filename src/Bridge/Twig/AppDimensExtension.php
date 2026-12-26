<?php

declare(strict_types=1);

namespace AppDimens\Bridge\Twig;

use AppDimens\Css\Literals;
use AppDimens\Css\Page;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Twig, with or without Symfony:
 *
 * - `{{ appdimens_styles() }}` in the head;
 * - `{{ dimens({padding: '8sdp 16sdp', 'font-size': '14ssp'}) }}` inside a `style` attribute;
 * - `{{ '8sdp 16sdp'|dimen }}` for one value.
 */
final class AppDimensExtension extends AbstractExtension
{
    public function __construct(private readonly Page $page)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('appdimens_styles', $this->page->styles(...), ['is_safe' => ['html']]),
            new TwigFunction('dimens', Literals::style(...)),
        ];
    }

    public function getFilters(): array
    {
        return [new TwigFilter('dimen', Literals::value(...))];
    }
}
