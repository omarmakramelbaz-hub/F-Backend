<?php

namespace App\Support;

/** Branches that sell services (a barber shop), not goods: items are counted one by one and carry no unit. */
final class ServiceBranches
{
    private const BRANCHES = ['f:364'];

    public static function is($branch): bool
    {
        $value = is_array($branch) ? ($branch['value'] ?? null) : $branch;
        return Client::isHome() && is_string($value) && in_array($value, self::BRANCHES, true);
    }
}
