<?php

declare(strict_types=1);

namespace AppDimens\Css;

use AppDimens\DimenMetrics;
use AppDimens\UiModeType;

/**
 * Screen sent by the browser in HTTP client hints. Only Chromium browsers send them, over HTTPS and from the second
 * request on, so treat the answer as optional: good to choose the size of an image drawn on the server, not to lay out
 * the page. {@see Stylesheet::responsive()} needs no hints.
 */
final class ClientHints
{
    /** Response headers that ask for the hints and keep caches correct. */
    public const RESPONSE_HEADERS = [
        'Accept-CH' => 'Sec-CH-Viewport-Width, Sec-CH-Viewport-Height, Sec-CH-DPR',
        'Vary' => 'Sec-CH-Viewport-Width, Sec-CH-Viewport-Height, Sec-CH-DPR',
    ];

    /**
     * @param array<string, mixed> $server `$_SERVER`, or request headers by name
     *
     * @return DimenMetrics|null null unless the browser sent both sides of the window
     */
    public static function metrics(array $server): ?DimenMetrics
    {
        $values = [];
        foreach ($server as $name => $value) {
            $name = strtolower(strtr((string) $name, '_', '-'));
            $values[str_starts_with($name, 'http-') ? substr($name, 5) : $name] = is_array($value) ? reset($value) : $value;
        }
        $width = self::number($values['sec-ch-viewport-width'] ?? null, 1.0, 20000.0);
        $height = self::number($values['sec-ch-viewport-height'] ?? null, 1.0, 20000.0);
        if ($width === null || $height === null) {
            return null;
        }
        $agent = $values['user-agent'] ?? '';

        return new DimenMetrics(
            $width,
            $height,
            self::number($values['sec-ch-dpr'] ?? null, 0.1, 10.0) ?? 1.0,
            uiMode: self::uiMode(is_string($agent) ? $agent : ''),
        );
    }

    /** Kind of device from the user agent, with the rules of the Web library. For `<html data-ad-mode="…">`. */
    public static function uiMode(string $userAgent): UiModeType
    {
        return match (1) {
            preg_match('/SmartTV|SMART-TV|Tizen.+TV|Web0S|WebOS|HbbTV|AppleTV|GoogleTV|Android TV|BRAVIA|NetCast|Roku|CrKey|AFT[A-Z]/i', $userAgent) => UiModeType::TELEVISION,
            preg_match('/OculusBrowser|PicoBrowser|Quest \d|Mobile VR/i', $userAgent) => UiModeType::VR_HEADSET,
            preg_match('/\bWatch\b|Wear ?OS/i', $userAgent) => UiModeType::WATCH,
            preg_match('/Android Automotive|\bAAOS\b/i', $userAgent) => UiModeType::CAR,
            default => UiModeType::NORMAL,
        };
    }

    /** The visitor controls these headers, so anything odd counts as absent. */
    private static function number(mixed $value, float $min, float $max): ?float
    {
        if (!is_string($value) || preg_match('/^"?(\d{1,6}(?:\.\d{1,6})?)"?$/D', trim($value), $m) !== 1) {
            return null;
        }
        $number = (float) $m[1];

        return $number >= $min && $number <= $max ? $number : null;
    }

    private function __construct()
    {
    }
}
