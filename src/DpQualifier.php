<?php

declare(strict_types=1);

namespace AppDimens;

/** Side of the screen that drives the scaling: `sdp`, `hdp` or `wdp`. */
enum DpQualifier: string
{
    case SMALL_WIDTH = 's';
    case HEIGHT = 'h';
    case WIDTH = 'w';
}
