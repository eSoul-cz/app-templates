<?php

declare(strict_types=1);

namespace App\Domain\Admin;

/**
 * What may happen to an account of the administration: at least one administrator always remains, and nobody
 * revokes their own access. Pure: the handlers read the facts under a lock and ask here.
 */
final class AdminAccountRule
{
    /**
     * @param  bool  $targetIsAdministrator  the target is an administrator now
     * @param  bool  $staysAdministrator  the target is an administrator after the change
     * @param  bool  $otherAdministratorRemains  an administrator other than the target exists
     */
    public static function refuseRoleChange(bool $targetIsAdministrator, bool $staysAdministrator, bool $otherAdministratorRemains): ?AdminAccountRefusal
    {
        return self::leavesNoAdministrator($targetIsAdministrator, $staysAdministrator, $otherAdministratorRemains)
            ? AdminAccountRefusal::LastAdministrator
            : null;
    }

    public static function refuseRevocation(bool $isOwnAccount, bool $targetIsAdministrator, bool $otherAdministratorRemains): ?AdminAccountRefusal
    {
        if ($isOwnAccount) {
            return AdminAccountRefusal::OwnAccount;
        }

        return self::leavesNoAdministrator($targetIsAdministrator, false, $otherAdministratorRemains)
            ? AdminAccountRefusal::LastAdministrator
            : null;
    }

    /** The one statement of the last administrator rule, for a role change and for a revocation. */
    private static function leavesNoAdministrator(bool $targetIsAdministrator, bool $targetStaysAdministrator, bool $otherAdministratorRemains): bool
    {
        return $targetIsAdministrator && ! $targetStaysAdministrator && ! $otherAdministratorRemains;
    }
}
