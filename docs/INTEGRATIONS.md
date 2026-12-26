# Integrations

## Laravel (10 to 13)

`composer require bodenberg/appdimens` is all: Laravel finds the package by itself. Versions 10 and 11
still work, but Laravel no longer fixes security problems in them.

```blade
<head>
    @appdimensStyles
</head>
<body>
    <div style="@dimens(['padding' => '8sdp 16sdp'])">…</div>
</body>
```

To use classes such as `p:16sdp`, add the middleware in `bootstrap/app.php`. It writes the variables and the rules in the
head, so `@appdimensStyles` is no longer needed:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: \AppDimens\Bridge\Laravel\CompileDimens::class);
})
```

It uses the nonce of `Vite::useCspNonce()` when there is one. With the directive, pass it: `@appdimensStyles($nonce)`.

`php artisan vendor:publish --tag=appdimens-config` creates `config/appdimens.php`, with the strategies, your custom
strategies and the cache store. In your classes, ask for `AppDimens\Css\Page` or `AppDimens\Custom\StrategyRegistry`.

## Symfony (6.4 to 8) and Twig

Register the bundle in `config/bundles.php`:

```php
AppDimens\Bridge\Symfony\AppDimensBundle::class => ['all' => true],
```

```yaml
# config/packages/app_dimens.yaml
app_dimens:
    strategies: [scaled, auto]
    custom: '%kernel.project_dir%/config/dimens.json'   # optional
    compile_classes: true                               # rules for class="p:16sdp" in every HTML response
```

```twig
<head>{{ appdimens_styles() }}</head>
<div style="{{ dimens({padding: '8sdp 16sdp', 'font-size': '14ssp'}) }}">…</div>
```

With `compile_classes` you may leave `appdimens_styles()` out. For a Content-Security-Policy, pass the nonce to the
function, or put it in the request attribute `csp_nonce`.

Without Symfony, add the extension to Twig:

```php
$twig->addExtension(new AppDimens\Bridge\Twig\AppDimensExtension(new AppDimens\Css\Page()));
```

## WordPress (6.9 or later)

Build the plugin with `php tools/build-wordpress.php`, then upload `dist/appdimens-wordpress.zip` in **Plugins → Add New →
Upload Plugin**. Each CI run also keeps the zip as an artifact.

- **Blocks:** open **Advanced** and add a class such as `p:16sdp` or `fs@sw600:18ssp`.
- **CSS and `theme.json`:** `calc(16 * var(--sdp))` works as a spacing or font size.
- **Settings → AppDimens:** the strategies on every page, and your custom strategies in JSON.
- **Themes:** `add_filter('appdimens_custom_strategies', fn () => get_theme_file_path('dimens.json'))`, and
  `appdimens_strategies` for the list of strategies.

The editor shows the classes that a post had when it opened. Save and reload to see a new one there.

## Any other framework

Call `inject()` on the finished page:

```php
ob_start(static fn (string $html): string => (new AppDimens\Css\Page())->inject($html));
```

HTML that arrives later, by htmx, Livewire or Turbo frames, has no head to receive rules. Put `<style>` with
`$page->rules($html)` in the fragment, or load [appdimens-web](https://github.com/bodenberg/appdimens-web), which watches
the page.

## Images and PDFs

```php
$d = new Dimens(DimenMetrics::fromPixels(imagesx($image), imagesy($image), density: 2));
$size = Resize::text($title, $d->sdpPx(200), $d->sdpPx(40), function (string $text, float $size) use ($font): array {
    $box = imagettfbbox($size, 0, $font, $text);

    return [$box[2] - $box[0], $box[1] - $box[7]];
});
```
