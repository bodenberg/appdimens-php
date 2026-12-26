# Custom strategies

A custom strategy is your own rule for how sizes grow. The JSON document, the formula language, the built-ins and the
presets are the ones of the whole family, described in the
[hub](https://github.com/bodenberg/appdimens/blob/main/DOCS/CUSTOM.md).

```php
use AppDimens\Custom\ScalingStrategy;
use AppDimens\Custom\StrategyRegistry;
use AppDimens\Dimens;
use AppDimens\DimenMetrics;

$registry = new StrategyRegistry();

// 1. The shared JSON document (text or a PHP array)
$registry->load('{
  "version": 1,
  "default": "brand",
  "strategies": [
    { "id": "brand", "curve": { "type": "power", "exponent": 0.8 }, "clamp": { "min": 0.9, "max": 1.6 } },
    { "id": "tablet", "extends": "brand", "rules": [
      { "when": { "smallestWidth": { "min": 600 } }, "set": { "multiplier": 0.9 } }
    ] }
  ]
}');

// 2. A text formula
$registry->add(ScalingStrategy::formula('base * pow(sw / 360, 0.8)', 'hud'));

// 3. PHP code that gives the factor of a screen
$registry->add(ScalingStrategy::factorFrom('steps', fn (DimenMetrics $m): float => $m->smallestWidth >= 600 ? 1.4 : 1.0));

$d = new Dimens(new DimenMetrics(800, 1280), $registry);
$d->cdp(16);            // the default, "brand"
$d->cdp(16, 'hud');     // by id
$d->csp(14, 'steps');   // text, with the font-scale policy of the strategy
$d->cdpPx(16, 'brand'); // physical pixels
$d->dimen('16cdp-hud'); // from text
```

## In CSS

`16cdp-brand` becomes `calc(16 * var(--cdp-brand))`, and `Page` writes the variable:

```php
use AppDimens\Css\Page;

$page = Page::fromConfig(['custom' => ['id' => 'brand', 'curve' => ['type' => 'power', 'exponent' => 0.8]]]);
echo $page->inject('<html><head></head><body class="p:16cdp-brand fs:14csp-brand"></body></html>');
```

Some strategies cannot become CSS without JavaScript: PHP code, `valueClamp`, formulas that are not `base × something`,
the pixel density, an aspect-ratio sensitivity above 0.01, and curves that depend on width and height at the same time.
`Stylesheet` throws an error with the reason, and `Page` writes it as a comment in the CSS so that the page still works.
Rules for TVs, watches and multi-window never apply in plain CSS, and a screen from 600 dp counts as a tablet.

## Safety

A document may come from a settings page. Formulas are read by a parser that only knows numbers, operators and the
functions of the specification. They are never run as PHP, have no loops, and are limited to 10,000 characters and 200
levels. A document with an error is rejected as a whole and the message says where the error is. A division by zero gives
a result that is not finite, as in every library of the family: check `is_finite()` before you draw with untrusted formulas.
