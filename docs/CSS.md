# CSS

## The three ways to write a size

| Where | Example | Who writes the CSS |
|---|---|---|
| A class | `class="p:16sdp"` | `Page::inject()` or `ClassCompiler` |
| An attribute | `data-dimen="padding: 8sdp 16sdp; font-size: 14ssp"` | the same |
| Your CSS or `style` | `calc(16 * var(--sdp))` | you, or `Literals` |

```php
use AppDimens\Css\Literals;

Literals::value('8sdp 16sdp');  // calc(8 * var(--sdp)) calc(16 * var(--sdp))
Literals::style(['padding' => '8sdp', 'fontSize' => '14ssp']); // for a style attribute: escape it with htmlspecialchars()
Literals::stylesheet('.card { gap: 8sdp }');
```

## Classes

`<property><@condition…>:<value>`, with `_` for a space and `!` at the end for `!important`:

- `p:16sdp`, `px:8sdp`, `m:-4sdp`, `gap:8sdp`, `w:200sdp`, `size:40sdp`, `r:8sdp`, `fs:14ssp`, `lh:20ssp`
- any CSS property or custom property: `inset:4sdp_auto`, `--gap:8sdp`
- conditions: `@landscape`, `@portrait`, `@sw600`, `@w840`, `@h480`, device modes (`@tv`, `@watch`…) and `@mw`
  (multi-window)

The device modes need `<html data-ad-mode="tv">`. Set it in your template, for example with
`ClientHints::uiMode($_SERVER['HTTP_USER_AGENT'] ?? '')->value`, or load appdimens-web, which sets it.

Classes of other tools, such as Tailwind's `md:flex`, are left alone.

## Which variables a page needs

```php
use AppDimens\Css\Page;
use AppDimens\Css\Stylesheet;
use AppDimens\Strategy;

echo (new Stylesheet([Strategy::SCALED, Strategy::AUTO]))->responsive(); // every name of two strategies
echo Stylesheet::forCss('.a { margin: 8sdp }')->responsive();            // only what this CSS uses

$page = new Page([Strategy::AUTO]); // --asdp… on every page; classes bring any other name by themselves
echo $page->styles(nonce: 'r4nd0m');
```

`Page` takes a cache function as its third argument. The framework integrations pass theirs.

## What plain CSS cannot know

| Subject | In the CSS | With `Dimens`, or with appdimens-web on the page |
|---|---|---|
| scaled, percent, fluid, fit, fill, interpolated, perimeter, diagonal | exact | exact |
| power, auto, logarithmic, most custom strategies | within 0.1 % | exact |
| `a` names (aspect ratio) | same as without `a` | exact |
| `i` names (ignore multi-window) | same as without `i` | exact |
| Font size set in the browser | ignored by `ssp` | followed |
| `Px` names, and text with an inverter | an error: they only exist as numbers | available |

The `Px` names never fail silently: `Literals` throws, and a class with one is ignored.

If a visitor's browser font size must be respected and the page has no JavaScript, use `rem` for body text.

When the page loads appdimens-web, its values replace the ones above as soon as it starts, and nothing else changes.

## One known screen

```php
use AppDimens\Css\Stylesheet;
use AppDimens\Dimens;
use AppDimens\DimenMetrics;

$tv = new Dimens(new DimenMetrics(960, 540, density: 2));
echo (new Stylesheet())->fixed($tv);            // :root{--sdp:1.8px;…}
echo (new Stylesheet())->fixed($tv, '#stage');  // for one element
```

Use it for a kiosk, a screenshot or a PDF made from HTML. For e-mail, where variables do not work, write the numbers with
`$tv->css('8sdp 16sdp')`.
