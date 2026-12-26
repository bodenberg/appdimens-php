<?php

declare(strict_types=1);

namespace AppDimens;

/** Every error this library raises: an unknown name, a malformed document or formula, a number that is not finite. */
final class AppDimensException extends \InvalidArgumentException
{
}
