<?php

declare(strict_types=1);

namespace AppDimens;

/** Device names used by the rules and formulas of custom strategies. */
enum DeviceClass: string
{
    case PHONE = 'phone';
    case TABLET = 'tablet';
    case DESKTOP = 'desktop';
    case TV = 'tv';
    case WATCH = 'watch';
    case CAR = 'car';
    case VR = 'vr';

    /** Smallest width (dp) from which a normal window counts as a tablet. */
    public const TABLET_MIN_SMALLEST_WIDTH = 600.0;
}
