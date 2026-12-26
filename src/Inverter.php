<?php

declare(strict_types=1);

namespace AppDimens;

/** Swaps the axis in one orientation only (`Ph`, `Lh`, `Pw`, `Lw` in the names). */
enum Inverter: string
{
    case DEFAULT = '';
    case PH_TO_LW = 'hLw';
    case PW_TO_LH = 'wLh';
    case LH_TO_PW = 'hPw';
    case LW_TO_PH = 'wPh';
    case SW_TO_LH = 'sLh';
    case SW_TO_LW = 'sLw';
    case SW_TO_PH = 'sPh';
    case SW_TO_PW = 'sPw';

    /** The inverter behind a name token (`hdpLw` → `PH_TO_LW`), or null when that axis has no such token. */
    public static function fromToken(DpQualifier $axis, string $token): ?self
    {
        return $token === '' ? self::DEFAULT : self::tryFrom($axis->value . $token);
    }

    /** Axis that is really read. Nothing changes on another axis or in the other orientation. */
    public function apply(DpQualifier $qualifier, bool $landscape): DpQualifier
    {
        $rule = $this->value;
        if ($rule === '' || $rule[0] !== $qualifier->value || ($rule[1] === 'L') !== $landscape) {
            return $qualifier;
        }

        return $rule[2] === 'h' ? DpQualifier::HEIGHT : DpQualifier::WIDTH;
    }
}
