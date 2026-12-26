<?php

declare(strict_types=1);

namespace AppDimens\Bridge\Laravel;

use AppDimens\Css\Page;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;

/**
 * Middleware that adds to each HTML page the variables and the rules for its classes (`p:16sdp`, `fs@sw600:18ssp`) and
 * `data-dimen` attributes. Uses the Vite nonce when the application has one.
 */
final class CompileDimens
{
    public function __construct(private readonly Page $page)
    {
    }

    public function handle(Request $request, \Closure $next): mixed
    {
        $response = $next($request);
        if ($response instanceof Response && str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            $html = $response->getContent();
            if (is_string($html) && $html !== '') {
                $original = $response->getOriginalContent();
                $response->setContent($this->page->inject($html, Vite::cspNonce(), !str_contains($html, '<style id="appdimens"')));
                $response->headers->remove('Content-Length'); // of the page before
                $response->original = $original; // tests read the view from here
            }
        }

        return $response;
    }
}
