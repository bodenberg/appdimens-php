<div align="center">

# AppDimens for PHP

**Write `16` once. AppDimens makes it the right size on phones, tablets, laptops and TVs, in CSS, images, PDFs and e-mail.**

[![CI](https://github.com/bodenberg/appdimens-php/actions/workflows/ci.yml/badge.svg)](https://github.com/bodenberg/appdimens-php/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-1d4ed8.svg)](composer.json)
[![License](https://img.shields.io/badge/license-Apache%202.0-15803d.svg)](LICENSE)

Part of the [AppDimens family](https://github.com/bodenberg/appdimens): the same names and the same math on every platform.

🇧🇷 [Resumo em português](#-resumo-em-português)

</div>

---

A server does not know the size of the visitor's screen. So this library does two things:

| You have | Use | You get |
|---|---|---|
| A web page | `Page`, `Stylesheet` | CSS that follows the window by itself, with no JavaScript |
| A screen you know: a PDF, an image, an e-mail, a kiosk | `Dimens` | Exact numbers |

## Install

```bash
composer require bodenberg/appdimens
```

PHP 8.1 or later, no other dependency. The package is not on Packagist yet: until then, add the repository to your
`composer.json` and require `dev-main` ([how](docs/PUBLISHING.md#before-the-package-is-published)).

## A web page

```php
use AppDimens\Css\Page;

$html = '<html><head></head><body class="p:16sdp fs@sw600:18ssp">Hello</body></html>';

echo (new Page())->inject($html);
```

`inject()` adds the CSS variables and a rule for each dimension class it finds. Laravel, Symfony and WordPress do this
for you: see [Integrations](docs/INTEGRATIONS.md).

You can also use the variables in your own CSS, or let PHP write the `calc()`:

```php
use AppDimens\Css\Literals;
use AppDimens\Css\Stylesheet;

$css = '.card { padding: 8sdp 16sdp; font-size: 14ssp }';

echo Stylesheet::forCss($css)->responsive(); // only the variables that this CSS uses
echo Literals::stylesheet($css);             // .card { padding: calc(8 * var(--sdp)) calc(16 * var(--sdp)); … }
```

The names of the variables and classes are the ones of [appdimens-web](https://github.com/bodenberg/appdimens-web), so a
page may load that library too. Details and limits: [CSS](docs/CSS.md).

## A screen you know

```php
use AppDimens\Dimens;
use AppDimens\DimenMetrics;

$d = new Dimens(new DimenMetrics(width: 411, height: 914, density: 2.625));

$d->sdp(16);              // 21.92: spacing that follows the smallest side
$d->ssp(14);              // text, follows the font scale
$d->asdp(16);             // "auto": linear on phones, gentle on large screens
$d->sdpPx(16);            // physical pixels
$d->dimen('16asdp');      // the same, from text
$d->css('8sdp 16sdp');    // '10.96px 21.92px', for e-mail and PDFs made from HTML

$image = DimenMetrics::fromPixels(1080, 1920, density: 3); // from the size of an image
```

Every name of the family works: `<strategy><s|h|w><dp|sp|em>` with the flags `a` (aspect ratio), `i` (ignore
multi-window), the inverters `Ph` `Lh` `Pw` `Lw`, and `Px`.

| Prefix | Strategy | Prefix | Strategy | Prefix | Strategy |
|---|---|---|---|---|---|
| none | scaled | `a` | auto | `i` | interpolated |
| `p` | percent | `dg` | diagonal | `log` | logarithmic |
| `pw` | power | `fl` | fill | `pr` | perimeter |
| `f` | fluid | `ft` | fit | `d` | density |

## Your own strategy

```php
use AppDimens\Custom\ScalingStrategy;
use AppDimens\Dimens;
use AppDimens\DimenMetrics;

$d = new Dimens(new DimenMetrics(800, 1280));

$hud = ScalingStrategy::formula('base * pow(sw / 360, 0.8)');
$d->cdp(16, $hud);

$d->strategies->load('{"id": "brand", "curve": {"type": "power", "exponent": 0.8}, "clamp": {"max": 1.6}}');
$d->cdp(16, 'brand');      // size
$d->csp(14, 'brand');      // text
```

The JSON is the same document that every AppDimens library reads. Formulas are parsed, never run as PHP. Details:
[Custom strategies](docs/CUSTOM.md).

## Also included

- `Resize::text()` finds the largest font size that fits a box.
- `$d->mm(10)`, `cm()`, `inch()` and `Units` convert physical units.
- `$d->rotate()`, `mode()` and `qualifier()` choose a value by orientation, device or size.
- `ClientHints` reads the screen that Chromium browsers can send.

## See it working

```bash
composer install
php -S localhost:8080 -t examples/gallery
```

The [gallery](examples/gallery/index.php) shows the 12 strategies, custom strategies from code and JSON, resize, physical
units, font scale and rotation.

## Precision and speed

- All 15,360 cases of the [shared conformance kit](https://github.com/bodenberg/appdimens/tree/main/conformance) pass.
- The CSS is compared with appdimens-web in Chromium: 430 names in 30 windows, at most 0.1 % apart.
- One `sdp(16)` takes about 0.1 µs, and reading a 40 KB page with 1,000 elements about 0.4 ms (PHP 8.3, no JIT). Run
  `composer bench` on your machine.
- There is no global state, so it is safe in Octane, Swoole and FrankenPHP workers.

## Docs

[CSS](docs/CSS.md) · [Integrations](docs/INTEGRATIONS.md) · [Custom strategies](docs/CUSTOM.md) · [Publishing](docs/PUBLISHING.md) · [Theory (hub)](https://github.com/bodenberg/appdimens/blob/main/DOCS/THEORY.md) · [AI skill](skills/appdimens-php/SKILL.md) · [LLMS.txt](LLMS.txt) · [Changelog](CHANGELOG.md)

---

<!-- appdimens-family:begin (maintained in bodenberg/appdimens tools/family_block.py) -->
## 🌍 AppDimens family

Same token names and the same math on every platform — [hub](https://github.com/bodenberg/appdimens) · [AI agent skills](https://github.com/bodenberg/appdimens-skills) · [custom strategies](https://github.com/bodenberg/appdimens/blob/main/DOCS/CUSTOM.md) (one JSON for every platform).

| Platform | Library | Scaled `16` |
|---|---|---|
| Android — Jetpack Compose, Views, Java | [appdimens-dynamic](https://github.com/bodenberg/appdimens-dynamic) | `16.sdp` · `16.sdp(context)` |
| Android — XML resources | [appdimens-sdps](https://github.com/bodenberg/appdimens-sdps) | `@dimen/_16sdp` |
| Android — XML text sizes | [appdimens-ssps](https://github.com/bodenberg/appdimens-ssps) | `@dimen/_16ssp` |
| Kotlin / Compose Multiplatform | [appdimens-kmp](https://github.com/bodenberg/appdimens-kmp) | `16.sdp` |
| iOS · macOS — SwiftUI, UIKit, AppKit, Metal | [appdimens-ios](https://github.com/bodenberg/appdimens-ios) | `16.sdp` |
| Flutter | [appdimens-flutter](https://github.com/bodenberg/appdimens-flutter) | `16.sdp` |
| React Native / Expo | [appdimens-react-native](https://github.com/bodenberg/appdimens-react-native) | `sdp(16)` |
| Web — HTML/CSS, React, Vue, Svelte, Angular | [appdimens-web](https://github.com/bodenberg/appdimens-web) | `sdp(16)` · `16sdp` |
| .NET — MAUI, WPF, WinForms, WinUI, Android | [appdimens-net-binding](https://github.com/bodenberg/appdimens-net-binding) | `16.Sdp()` · `{sdp:16}` |
| Qt 5/6 — QML, Widgets | [appdimens-qt](https://github.com/bodenberg/appdimens-qt) | `AppDimens.sdp(16)` · `16_sdp` |
| GTK 3/4 and portable C99 | [appdimens-gtk](https://github.com/bodenberg/appdimens-gtk) | `16sdp` (CSS) · `ad_sdp(&m, 16)` |
| LVGL 8/9 — MCUs, embedded Linux | [appdimens-lvgl](https://github.com/bodenberg/appdimens-lvgl) | `lv_ad_sdp(16)` |
| Roku — BrightScript / SceneGraph | [appdimens-roku](https://github.com/bodenberg/appdimens-roku) | `sdp(16)` · `ad.sdp(16)` |
| Python — Tkinter, Qt, Kivy, pygame, Blender | [appdimens-py](https://github.com/bodenberg/appdimens-py) | `ad.sdp(16)` |
| PHP — Laravel, Symfony, WordPress | **appdimens-php** (this repository) | `$d->sdp(16)` · `16sdp` |
| Rust — egui, iced, Slint, Bevy, embedded | [appdimens-rust](https://github.com/bodenberg/appdimens-rust) | `d.sdp(16.0)` |
| HarmonyOS — ArkTS, ArkUI | [appdimens-harmonyos](https://github.com/bodenberg/appdimens-harmonyos) | `sdp(16)` |
| Go — Fyne, Gio, Ebitengine | [appdimens-go](https://github.com/bodenberg/appdimens-go) | `d.Sdp(16)` |
| Games — Unity, Unreal, Godot, C/C++, .NET, Android | [appdimens-games](https://github.com/bodenberg/appdimens-games) | `64f.ASdp()` · `AppDimens.asdp(64)` · `appdimens::asdp(64)` |

<!-- appdimens-family:end -->

## 🇧🇷 Resumo em português

**AppDimens para PHP** ajusta tamanhos (espaçamentos, fontes, ícones) ao tamanho da tela. Como o servidor não conhece a
tela do visitante, a biblioteca tem dois usos:

- **Páginas web:** `(new Page())->inject($html)` coloca na página as variáveis CSS e as regras das classes, como
  `class="p:16sdp fs@sw600:18ssp"`. O navegador acompanha a janela sozinho, sem JavaScript.
- **Telas conhecidas** (PDF, imagem, e-mail, quiosque): `(new Dimens(new DimenMetrics(411, 914)))->sdp(16)` devolve o
  número exato.

Tem integração com Laravel, Symfony e WordPress, as 12 estratégias da família e as estratégias personalizadas em JSON.
Ainda não está no Packagist: veja [como instalar antes da publicação](docs/PUBLISHING.md#before-the-package-is-published).

## Author

**Jean Bodenberg** — [@bodenberg](https://github.com/bodenberg) · Apache 2.0
