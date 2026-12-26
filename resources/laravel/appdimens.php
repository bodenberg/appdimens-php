<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Strategies
    |--------------------------------------------------------------------------
    |
    | Built-in strategies whose CSS variables go on every page, so that your own CSS files can use them:
    | scaled, percent, power, fluid, auto, diagonal, fill, fit, interpolated, logarithmic, perimeter, density.
    | Dimension classes bring the variables they need by themselves.
    |
    */

    'strategies' => ['scaled'],

    /*
    |--------------------------------------------------------------------------
    | Custom strategies
    |--------------------------------------------------------------------------
    |
    | The AppDimens JSON document: a path that ends in .json, the JSON text, or the same structure as an array.
    |
    */

    'custom' => null,

    /*
    |--------------------------------------------------------------------------
    | Cache store
    |--------------------------------------------------------------------------
    |
    | Keeps the generated CSS. null uses the default store and false generates it on every request.
    |
    */

    'cache' => null,

];
