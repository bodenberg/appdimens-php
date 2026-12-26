<?php

declare(strict_types=1);

namespace AppDimens;

/** What a value is for: layout, text that follows the user's font scale, or text that ignores it. */
enum Kind: string
{
    case DP = 'dp';
    case SP = 'sp';
    case EM = 'em';
}
