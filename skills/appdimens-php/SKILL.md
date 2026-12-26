---
name: appdimens-php
description: Use for responsive sizing in PHP projects — Laravel/Blade, Symfony/Twig, WordPress themes, blocks and plugins, plain PHP pages, and server-made PDFs, images or e-mail — and whenever the user mentions appdimens (PHP), `bodenberg/appdimens`, `@appdimensStyles`, `appdimens_styles()`, or sdp/ssp/asdp sizes in PHP templates.
---

# appdimens (PHP) — workflow

**Library:** `bodenberg/appdimens` 3.3.0, PHP 8.1+, no dependencies. Not on Packagist yet: use a `vcs` repository with
`dev-main` (docs/PUBLISHING.md). Same names and math as the whole AppDimens family.

## First decide which use it is

- **HTML page:** the server does not know the screen. Never build a `Dimens` from a guess, from the user agent or from
  client hints to lay out a page. Send responsive CSS: `Page`, `Stylesheet`, `Literals`.
- **Known screen** (PDF, image, e-mail, kiosk): `new Dimens(new DimenMetrics($w, $h, $density))` or
  `DimenMetrics::fromPixels(...)`.

## HTML pages

1. Turn it on once: Laravel middleware `CompileDimens` (or `@appdimensStyles` in the head); Symfony bundle with
   `compile_classes: true` (or `appdimens_styles()`); WordPress plugin; anything else `$page->inject($html)`.
2. Replace fixed sizes: classes `p:16sdp`, `fs@sw600:18ssp`; or in `style`, `Literals::style(['padding' => '8sdp'])`,
   `@dimens([...])` in Blade, `dimens({...})` in Twig; or in CSS files `calc(16 * var(--sdp))`.
3. Spacing `sdp`, text `ssp`. For pages also seen on large monitors prefer `asdp` / `assp`, and add `auto` to the
   strategies of the configuration if CSS files use `--asdp`.
4. Check at 360, 768 and 1440 px wide, in both orientations.

## Known screens

`$d->sdp(16)`, `$d->sspPx(14)`, `$d->dimen('16asdp')`, `$d->css('8sdp 16sdp')`. Images and PDFs in pixels use the `Px`
names. `Resize::text()` finds a font size that fits. One `Dimens` per screen, reused.

## Custom strategies

Only when the project has them: `$registry->load($json)`, then `cdp(16, 'id')` / `csp(14, 'id')`, or `16cdp-id` in classes
and CSS. Never invent ids. If a page shows `/* appdimens: … */` in its CSS, the comment says why CSS cannot express that
strategy.

## Don'ts

- Don't use `Px` names in CSS: they only exist as numbers, and `Literals` throws.
- Don't expect the `a` and `i` flags or the browser font size to act in plain CSS (docs/CSS.md has the table).
- Don't escape `Literals::style()` twice: Blade's `@dimens` and Twig escape already; in plain PHP use `htmlspecialchars()`.
- Don't multiply a `Px` value by the density again.

For other platforms, use the skill of that library: `npx appdimens-skills` (https://github.com/bodenberg/appdimens-skills).
