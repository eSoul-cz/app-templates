<?php

declare(strict_types=1);

namespace App\Domain\Admin;

/** Why a change of an administration account was refused; callers react to the case, never to a message. */
enum AdminAccountRefusal: string
{
    /** The change would leave the administration without an administrator. */
    case LastAdministrator = 'last_administrator';

    /** An account may not revoke its own access. */
    case OwnAccount = 'own_account';
}
