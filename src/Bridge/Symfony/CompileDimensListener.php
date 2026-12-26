<?php

declare(strict_types=1);

namespace AppDimens\Bridge\Symfony;

use AppDimens\Css\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Adds to each HTML page the variables and the rules for its dimension classes. With a Content-Security-Policy, set the
 * request attribute `csp_nonce` to the nonce of the style.
 */
final class CompileDimensListener
{
    public function __construct(private readonly Page $page)
    {
    }

    public function onResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        if (!$event->isMainRequest() || $response instanceof StreamedResponse
            || !str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            return;
        }
        $html = $response->getContent();
        if (!is_string($html) || $html === '') {
            return;
        }
        $nonce = $event->getRequest()->attributes->get('csp_nonce');
        $response->setContent($this->page->inject($html, is_string($nonce) ? $nonce : null, !str_contains($html, '<style id="appdimens"')));
        $response->headers->remove('Content-Length'); // of the page before
    }
}
