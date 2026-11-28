<?php

declare(strict_types=1);

namespace App\Services\Auth;

enum LoginStatus
{
    case Success;
    case InvalidCredentials;
    case Throttled;
}
