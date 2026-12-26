<?php

declare(strict_types=1);

namespace AppDimens;

/** Kind of device, with the same names as the other AppDimens libraries. */
enum UiModeType: string
{
    case NORMAL = 'normal';
    case TELEVISION = 'tv';
    case CAR = 'car';
    case WATCH = 'watch';
    case DESK = 'desk';
    case APPLIANCE = 'appliance';
    case VR_HEADSET = 'vr';
    case UNDEFINED = 'undefined';
    case FOLD_OPEN = 'fold-open';
    case FOLD_CLOSED = 'fold-closed';
    case FOLD_HALF_OPENED = 'fold-half';
    case FLIP_OPEN = 'flip-open';
    case FLIP_CLOSED = 'flip-closed';
    case FLIP_HALF_OPENED = 'flip-half';

    /** Device class seen by the rules of a custom strategy. */
    public function device(float $smallestWidth): DeviceClass
    {
        return match ($this) {
            self::TELEVISION => DeviceClass::TV,
            self::CAR => DeviceClass::CAR,
            self::WATCH => DeviceClass::WATCH,
            self::DESK => DeviceClass::DESKTOP,
            self::VR_HEADSET => DeviceClass::VR,
            default => $smallestWidth >= DeviceClass::TABLET_MIN_SMALLEST_WIDTH ? DeviceClass::TABLET : DeviceClass::PHONE,
        };
    }
}
