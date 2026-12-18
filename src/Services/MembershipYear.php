<?php

namespace App\Services;

class MembershipYear
{
    public static function isOlderThanOneYear(string $value, ?int $currentYear = null): bool
    {
        if (!preg_match('/^MY(\d{4})$/i', trim($value), $matches)) {
            return false;
        }

        return (int) $matches[1] <= ($currentYear ?? (int) date('Y')) - 1;
    }
}