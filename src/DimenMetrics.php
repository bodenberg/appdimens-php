<?php

declare(strict_types=1);

namespace AppDimens;

/**
 * Immutable description of the screen, page or canvas a size is calculated for.
 *
 * PHP cannot see the visitor's screen, so these numbers always come from you: a PDF page, an image being drawn, an
 * e-mail column, or browser hints ({@see Css\ClientHints}). `width` and `height` are logical units (dp, the same as
 * CSS px). A number that is not finite and positive falls back to its default, as in the other libraries.
 */
final class DimenMetrics
{
    public const BASE_WIDTH = 300.0;
    public const BASE_HEIGHT = 533.0;
    public const REFERENCE_ASPECT_RATIO = 1.78;

    public readonly float $width;
    public readonly float $height;
    /** Shorter side of the device. Larger than both sides of the window in some split screens. */
    public readonly float $smallestWidth;
    /** Physical pixels per logical unit. */
    public readonly float $density;
    /** Text size chosen by the user, 1 = normal. */
    public readonly float $fontScale;
    public readonly bool $landscape;
    public readonly bool $multiWindow;
    public readonly UiModeType $uiMode;
    public readonly DeviceClass $device;
    /** Physical pixels per inch, used by mm, cm and inch. */
    public readonly float $dpi;

    public readonly float $shortSide;
    public readonly float $longSide;
    /** longSide / shortSide, or 1 when a side is zero. */
    public readonly float $aspectRatio;
    /** ln(aspectRatio / 1.78) */
    public readonly float $logAspectRatio;

    public function __construct(
        float $width = self::BASE_WIDTH,
        float $height = self::BASE_HEIGHT,
        float $density = 1.0,
        float $fontScale = 1.0,
        ?float $smallestWidth = null,
        ?bool $landscape = null,
        bool $multiWindow = false,
        UiModeType $uiMode = UiModeType::NORMAL,
        ?DeviceClass $device = null,
        ?float $dpi = null,
    ) {
        $this->width = self::positive($width, 0.0);
        $this->height = self::positive($height, 0.0);
        $this->shortSide = min($this->width, $this->height);
        $this->longSide = max($this->width, $this->height);
        $this->smallestWidth = self::positive($smallestWidth, $this->shortSide > 0.0 ? $this->shortSide : self::BASE_WIDTH);
        $this->density = self::positive($density, 1.0);
        $this->fontScale = self::positive($fontScale, 1.0);
        $this->landscape = $landscape ?? $this->width > $this->height;
        $this->multiWindow = $multiWindow;
        $this->uiMode = $uiMode;
        $this->device = $device ?? $uiMode->device($this->smallestWidth);
        // 160 dpi is density 1 on Android; the browser defines an inch as 96 CSS px, see Units.
        $this->dpi = self::positive($dpi, 160.0 * $this->density);
        $this->aspectRatio = $this->shortSide > 0.0 ? $this->longSide / $this->shortSide : 1.0;
        $this->logAspectRatio = log($this->aspectRatio / self::REFERENCE_ASPECT_RATIO);
    }

    /** From physical pixels, for example the size of an image: `DimenMetrics::fromPixels(1080, 1920, 3)`. */
    public static function fromPixels(float $widthPx, float $heightPx, float $density = 1.0, float $fontScale = 1.0): self
    {
        $density = self::positive($density, 1.0);

        return new self($widthPx / $density, $heightPx / $density, $density, $fontScale);
    }

    /** Length of an axis in dp. */
    public function axis(DpQualifier $qualifier): float
    {
        return match ($qualifier) {
            DpQualifier::SMALL_WIDTH => $this->smallestWidth,
            DpQualifier::HEIGHT => $this->height,
            DpQualifier::WIDTH => $this->width,
        };
    }

    private static function positive(?float $value, float $fallback): float
    {
        return $value !== null && $value > 0.0 && is_finite($value) ? $value : $fallback;
    }
}
