<?php

namespace App\Enums;

/**
 * Global credit status constants shared across angsuran, pelunasan, and bunga_menurun flows.
 */
final class CreditStatus
{
    public const REC_ACTIVE = 'AC';
    public const REC_PAID_OFF = 'PT';
    public const REC_BLACKLIST = 'BL';
    public const REC_CLOSED = 'CL';

    public const STATUS_ACTIVE = 'A';
    public const STATUS_DONE = 'D';

    /**
     * Resolve final STATUS_REC when a credit is paid off.
     * Principal discount triggers BL (Blacklist); full payoff without principal discount is PT.
     */
    public static function resolvePayoffStatus(float $discountPrincipal = 0): string
    {
        return $discountPrincipal > 0 ? self::REC_BLACKLIST : self::REC_PAID_OFF;
    }

    public static function shouldBlacklist(string $statusRec): bool
    {
        return $statusRec === self::REC_BLACKLIST;
    }

    public static function isClosedStatus(string $statusRec): bool
    {
        return in_array($statusRec, [self::REC_PAID_OFF, self::REC_BLACKLIST, self::REC_CLOSED], true);
    }
}
