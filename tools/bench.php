<?php

/** `composer bench`: time of the usual operations, best of 5 rounds. */

declare(strict_types=1);

use AppDimens\Css\Page;
use AppDimens\Css\Stylesheet;
use AppDimens\Custom\ScalingStrategy;
use AppDimens\Dimens;
use AppDimens\DimenMetrics;
use AppDimens\Strategy;

require __DIR__ . '/../vendor/autoload.php';

$d = new Dimens(new DimenMetrics(411, 914, 2.625));
$formula = ScalingStrategy::formula('base * pow(sw / 360, 0.8)');
$page = new Page();
$html = '<html><head></head><body>' . str_repeat('<div class="card p:16sdp m@sw600:8sdp"><p class="fs:14ssp">Some text here</p></div>', 500) . '</body></html>';
$plain = strtr($html, ['sdp' => '', 'ssp' => '']);
$page->variables();

foreach ([
    'sdp(16)' => [100000, static fn () => $d->sdp(16)],
    'dimen("16asdp")' => [50000, static fn () => $d->dimen('16asdp')],
    'cdp(16, formula)' => [20000, static fn () => $d->cdp(16, $formula)],
    'new Dimens + 1 size' => [20000, static fn () => (new Dimens(new DimenMetrics(800, 600)))->sdp(16)],
    'scaled CSS' => [200, static fn () => (new Stylesheet())->responsive()],
    'CSS of the 12 strategies' => [10, static fn () => (new Stylesheet(Strategy::cases()))->responsive()],
    sprintf('page of %d KB, 1000 elements', strlen($html) / 1024) => [50, static fn () => $page->inject($html)],
    'the same page, no classes' => [200, static fn () => $page->inject($plain)],
] as $name => [$times, $run]) {
    $best = INF;
    for ($round = 0; $round < 5; $round++) {
        $start = hrtime(true);
        for ($i = 0; $i < $times; $i++) {
            $run();
        }
        $best = min($best, (hrtime(true) - $start) / $times);
    }
    printf("%-34s %10.2f µs\n", $name, $best / 1000);
}
