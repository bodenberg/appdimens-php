<?php

declare(strict_types=1);

// The CSS under test, as JSON, for compare.mjs.

use AppDimens\AppDimensException;
use AppDimens\Css\Stylesheet;
use AppDimens\Custom\StrategyRegistry;
use AppDimens\Strategy;

require __DIR__ . '/../../vendor/autoload.php';

$document = (string) file_get_contents(__DIR__ . '/strategies.json');
$registry = new StrategyRegistry();
$registry->load($document);
$css = (new Stylesheet(Strategy::cases()))->responsive();
$custom = [];
$refused = [];
foreach ($registry->all() as $id => $strategy) {
    try {
        $css .= Stylesheet::forCss("1cdp-$id 1csp-$id", $registry)->responsive();
        $custom[] = $id;
    } catch (AppDimensException $e) {
        $refused[$id] = $e->getMessage();
    }
}

echo json_encode(['css' => $css, 'custom' => $custom, 'refused' => $refused, 'document' => json_decode($document)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
