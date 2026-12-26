<?php

declare(strict_types=1);

namespace AppDimens;

enum UnitType: string
{
    case INCH = 'inch';
    case CM = 'cm';
    case MM = 'mm';
    case SP = 'sp';
    case DP = 'dp';
    case PX = 'px';
}
