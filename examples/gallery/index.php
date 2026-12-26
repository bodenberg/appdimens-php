<?php

/**
 * AppDimens gallery: everything the library does, on one page.
 *
 *   composer install
 *   php -S localhost:8080 -t examples/gallery
 *
 * The first half follows the browser window with CSS alone. The second half calculates numbers on the server for the
 * screen chosen in the form.
 */

declare(strict_types=1);

use AppDimens\Css\Literals;
use AppDimens\Css\Page;
use AppDimens\Css\Stylesheet;
use AppDimens\Custom\ScalingStrategy;
use AppDimens\Dimens;
use AppDimens\DimenMetrics;
use AppDimens\Resize;
use AppDimens\Strategy;

require __DIR__ . '/../../vendor/autoload.php';

$e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES);
$n = static fn (float $value): string => number_format($value, 2);

// ---- The screen chosen in the form. Visitors control these values, so each one has limits.

$screens = [
    'phone' => ['Phone', 411, 914, 2.625], 'small' => ['Small phone', 320, 568, 2.0], 'tablet' => ['Tablet', 800, 1280, 2.0],
    'laptop' => ['Laptop', 1280, 800, 1.5], 'tv' => ['TV', 960, 540, 2.0], 'watch' => ['Watch', 192, 192, 2.0],
];
$chosen = is_string($_GET['screen'] ?? null) && isset($screens[$_GET['screen']]) ? $_GET['screen'] : 'phone';
[$label, $width, $height, $density] = $screens[$chosen];
$rotated = isset($_GET['rotate']);
$fontScale = is_numeric($_GET['font'] ?? null) ? min(2.0, max(0.85, (float) $_GET['font'])) : 1.0;
if ($rotated) {
    [$width, $height] = [$height, $width];
}

// ---- The library: one Dimens per screen, and one Page for the CSS.

$page = Page::fromConfig(['strategies' => array_column(Strategy::cases(), 'value'), 'custom' => __DIR__ . '/strategies.json']);
$registry = $page->custom;                                                                  // custom strategies from JSON
$server = clone $registry;                                                                  // and more, made of PHP code
$server->add(ScalingStrategy::formula('base * pow(sw / 360, 0.8)', 'formula'));             // a text formula
$server->add(ScalingStrategy::factorFrom('steps', static fn (DimenMetrics $m): float => match (true) {
    $m->smallestWidth >= 840 => 1.6,
    $m->smallestWidth >= 600 => 1.35,
    default => 1.0,
}));
$dimens = new Dimens(new DimenMetrics($width, $height, $density, $fontScale), $server);

// ---- Text that fits a box. A real program would measure with GD, Imagick or its PDF library.

$sentence = 'Text that always fits';
$box = [$dimens->sdp(180), $dimens->sdp(36)];
$fitted = Resize::text($sentence, $box[0], $box[1], static fn (string $text, float $size): array => [strlen($text) * $size * 0.602, $size * 1.2], 6, 64, 0.25);

ob_start();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>AppDimens for PHP: gallery</title>
<style><?= Literals::stylesheet(<<<'CSS'
:root { color-scheme: light dark; --ink: #16202c; --soft: #5b6878; --paper: #f6f7f9; --card: #fff; --line: #dfe3e8; --accent: #1d4ed8 }
@media (prefers-color-scheme: dark) { :root { --ink: #e8edf3; --soft: #9aa7b6; --paper: #0f141a; --card: #171e26; --line: #2a343f; --accent: #7aa2ff } }
* { box-sizing: border-box }
body { margin: 0; background: var(--paper); color: var(--ink); font: 14px/1.5 system-ui, sans-serif }
main { max-width: 1120px; margin: 0 auto; padding: 20px 16px 48px }
h1 { font-size: 22assp; line-height: 1.15; margin: 0 0 6asdp }
h2 { font-size: 18px; margin: 36px 0 4px }
p { margin: 0 0 12px; color: var(--soft); max-width: 70ch }
code { font: 13px ui-monospace, monospace; color: var(--ink) }
.scroll { overflow-x: auto; border: 1px solid var(--line); border-radius: 8px; background: var(--card) }
table { border-collapse: collapse; width: 100%; font-variant-numeric: tabular-nums }
th, td { text-align: left; padding: 6px 12px; border-bottom: 1px solid var(--line); white-space: nowrap }
th { font-weight: 600; color: var(--soft) }
tr:last-child td { border-bottom: 0 }
td.n, th.n { text-align: right }
.bar { display: block; height: 14px; background: var(--accent); border-radius: 2px; max-width: 100% }
form { display: flex; flex-wrap: wrap; gap: 12px; align-items: end; margin: 12px 0 }
label { display: grid; gap: 2px; font-size: 13px; color: var(--soft) }
label.check { display: flex; align-items: center; gap: 6px; min-height: 38px }
select, input[type=number], button { font: inherit; min-height: 38px; padding: 6px 10px; border: 1px solid var(--line); border-radius: 6px; background: var(--card); color: var(--ink) }
button { background: var(--accent); border-color: var(--accent); color: var(--paper); font-weight: 600; cursor: pointer }
:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px }
.split { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: 20px; align-items: start }
.screen { border: 1px solid var(--line); background: var(--card); border-radius: 8px; overflow: hidden; max-width: 100% }
.live { border: 1px solid var(--line); background: var(--card) }
.live strong { display: block }
.box { border: 1px dashed var(--accent); display: grid; place-items: center; white-space: nowrap; font-family: ui-monospace, monospace; max-width: 100%; overflow: hidden }
.screen code, [data-dimen] code { font-size: 1em }
@media (max-width: 640px) {
  .bars tr { display: grid; grid-template-columns: 1fr auto; border-bottom: 1px solid var(--line); padding: 6px 0 }
  .bars tr:first-child, .bars tr:last-child { border-bottom: 0 }
  .bars tr:first-child { display: none }
  .bars td { border: 0; padding: 2px 12px }
  .bars td:last-child { grid-column: 1 / -1; width: auto !important }
}
.ruler { height: 12px; background: repeating-linear-gradient(90deg, var(--accent) 0 1px, transparent 1px 1mm); border: 1px solid var(--accent) }
CSS) ?></style>
</head>
<body>
<main>
<h1>AppDimens for PHP</h1>
<p>Resize the window or rotate the device: the first two sections follow it with CSS alone.</p>

<h2>Twelve strategies, live</h2>
<p>Each bar is 100 units wide. The CSS comes from <code>Stylesheet::responsive()</code>.</p>
<div class="scroll"><table class="bars">
<tr><th>Strategy</th><th>Name</th><th>100 units in this window</th></tr>
<?php foreach (Strategy::cases() as $strategy) { $name = $strategy->prefix() . 'sdp'; ?>
<tr><td><?= $strategy->value ?></td><td><code>100<?= $name ?></code></td><td style="width:70%"><span class="bar" style="<?= $e(Literals::style(['width' => "100$name"])) ?>"></span></td></tr>
<?php } ?>
<?php foreach ($registry->all() as $id => $strategy) { ?>
<tr><td>custom: <?= $e($id) ?></td><td><code>100cdp-<?= $e($id) ?></code></td><td><span class="bar" style="<?= $e(Literals::style(['width' => "100cdp-$id"])) ?>"></span></td></tr>
<?php } ?>
</table></div>

<h2>Classes, with no build step</h2>
<p><code>Page::inject()</code> finds them in the HTML and writes their rules.</p>
<div class="live p:16asdp r:8asdp p@landscape:12asdp_28asdp">
<strong class="fs:18assp fs@sw600:22assp">A card with responsive classes</strong>
<code>class="p:16asdp r:8asdp p@landscape:12asdp_28asdp"</code>
<div data-dimen="margin-top: 8asdp; font-size: 13assp; letter-spacing@sw600: 0.3asdp">And one line sized by <code>data-dimen</code>.</div>
</div>

<h2>Numbers for a screen you know</h2>
<p>For images, PDFs, e-mail or a kiosk. Choose a screen, turn it, or change the size of the text.</p>
<form>
<label>Screen <select name="screen"><?php foreach ($screens as $id => $screen) { ?><option value="<?= $id ?>"<?= $id === $chosen ? ' selected' : '' ?>><?= $screen[0] ?></option><?php } ?></select></label>
<label>Font scale <input type="number" name="font" min="0.85" max="2" step="0.05" value="<?= $fontScale ?>"></label>
<label class="check"><input type="checkbox" name="rotate"<?= $rotated ? ' checked' : '' ?>> Rotated</label>
<button>Calculate</button>
</form>
<div class="split">
<div>
<p data-test="screen"><?= $label ?>: <?= $width ?> × <?= $height ?> dp, density <?= $density ?>, <?= $dimens->metrics->landscape ? 'landscape' : 'portrait' ?></p>
<div class="scroll"><table>
<tr><th>Strategy</th><th class="n">16 dp</th><th class="n">with aspect ratio</th><th class="n">width axis</th><th class="n">text</th><th class="n">pixels</th></tr>
<?php foreach (Strategy::cases() as $strategy) { $p = $strategy->prefix(); ?>
<tr data-test="<?= $strategy->value ?>"><td><?= $strategy->value ?></td><td class="n"><?= $n($dimens->dimen("16{$p}sdp")) ?></td><td class="n"><?= $n($dimens->dimen("16{$p}sdpa")) ?></td><td class="n"><?= $n($dimens->dimen("16{$p}wdp")) ?></td><td class="n"><?= $n($dimens->dimen("16{$p}ssp")) ?></td><td class="n"><?= $n($dimens->dimen("16{$p}sdpPx")) ?></td></tr>
<?php } ?>
</table></div>
</div>
<div>
<p>Custom strategies, from JSON and from PHP code</p>
<div class="scroll"><table>
<tr><th>Strategy</th><th class="n"><code>cdp(16)</code></th><th class="n"><code>csp(16)</code></th></tr>
<?php foreach ($server->all() as $id => $strategy) { ?>
<tr data-test="custom-<?= $e($id) ?>"><td><?= $e($id) ?><?= $registry->find($id) === null ? ' (code)' : ' (JSON)' ?></td><td class="n"><?= $n($dimens->cdp(16, $id)) ?></td><td class="n"><?= $n($dimens->csp(16, $id)) ?></td></tr>
<?php } ?>
</table></div>
<p style="margin-top:12px">Other tools</p>
<div class="scroll"><table>
<tr><td style="white-space:normal"><code>rotate(16, 24)</code></td><td class="n"><?= $n($dimens->rotate(16, 24)) ?></td></tr>
<tr><td style="white-space:normal"><code>qualifier(16, [600 => 24, 840 => 32])</code></td><td class="n"><?= $n($dimens->qualifier(16, [600 => 24, 840 => 32])) ?></td></tr>
<tr><td style="white-space:normal"><code>spaceW(50)</code></td><td class="n"><?= $n($dimens->spaceW(50)) ?></td></tr>
<tr><td style="white-space:normal"><code>mm(10)</code>, dp</td><td class="n"><?= $n($dimens->mm(10)) ?></td></tr>
<tr><td style="white-space:normal"><code>inch(1)</code>, dp</td><td class="n"><?= $n($dimens->inch(1)) ?></td></tr>
<tr><td style="white-space:normal"><code>css('8sdp 16sdp')</code></td><td class="n"><?= $e($dimens->css('8sdp 16sdp')) ?></td></tr>
</table></div>
</div>
</div>

<h2>Text that fits, and physical units</h2>
<p><code>Resize::text()</code> found <strong data-test="fitted"><?= $n($fitted) ?></strong> px for a box of <?= $n($box[0]) ?> × <?= $n($box[1]) ?>, on the screen chosen above.</p>
<div class="box" style="width:<?= $n($box[0]) ?>px;height:<?= $n($box[1]) ?>px;font-size:<?= $n($fitted) ?>px"><?= $e($sentence) ?></div>
<p style="margin-top:12px">Ten millimetres in CSS:</p>
<div class="ruler" style="width:10mm"></div>

<h2>The screen, drawn with fixed values</h2>
<p><code>Stylesheet::fixed()</code> writes the values of one screen under a selector, so a page can hold several.</p>
<div class="screen" id="device" style="width:<?= min($width, 480) ?>px">
<div style="<?= $e(Literals::style(['padding' => '16sdp'])) ?>">
<div style="<?= $e(Literals::style(['fontSize' => '18ssp', 'fontWeight' => '600', 'lineHeight' => 1.2])) ?>">Inbox</div>
<div style="<?= $e(Literals::style(['fontSize' => '12ssp', 'marginTop' => '4sdp'])) ?>">Text with <code>ssp</code> follows the font scale.</div>
<div style="<?= $e(Literals::style(['fontSize' => '12sem', 'marginTop' => '4sdp'])) ?>">Text with <code>sem</code> does not.</div>
</div>
</div>
<style><?= (new Stylesheet())->fixed($dimens, '#device') ?></style>
</main>
</body>
</html>
<?php
echo $page->inject((string) ob_get_clean());
