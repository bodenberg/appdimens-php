<?php

declare(strict_types=1);

namespace AppDimens\Custom;

enum CurveType: string
{
    case LINEAR = 'linear';
    case POWER = 'power';
    case LOGARITHMIC = 'logarithmic';
    case INTERPOLATED = 'interpolated';
    case CONSTANT = 'constant';
    case BREAKPOINTS = 'breakpoints';
    case EXPRESSION = 'expression';
    /** A PHP closure. Cannot be written to JSON. */
    case CODE = 'code';
}
