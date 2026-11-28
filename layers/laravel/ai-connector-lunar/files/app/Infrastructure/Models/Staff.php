<?php

declare(strict_types=1);

namespace App\Infrastructure\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Lunar\Admin\Models\Staff as LunarStaff;

/**
 * Lunar's staff (the panel's users) that an assistant can act as: Lunar's own model plus Passport's tokens. It takes the
 * place of Lunar's through the auth provider `staff` (AiConnectorLunarServiceProvider); `name` is what the consent
 * screen and the list of connections show.
 *
 * @property bool $admin
 */
class Staff extends LunarStaff implements OAuthenticatable
{
    use HasApiTokens;

    /** @return Attribute<string, never> */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => mb_trim("{$this->first_name} {$this->last_name}"));
    }
}
