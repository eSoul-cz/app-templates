<?php

declare(strict_types=1);

namespace App\Infrastructure\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Eloquent models live in App\Infrastructure\Models. The factory lives in Database\Factories, so the
 * model names it with #[UseFactory] (Laravel would otherwise look for App\Models\User).
 *
 * `is_admin` and `must_change_password` are deliberately not mass assignable: `php artisan user:create`
 * and the code that owns the rule set them.
 *
 * @property bool $is_admin
 * @property bool $must_change_password
 * @property CarbonImmutable|null $last_login_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable implements
    // @esoul-slot user-interfaces
    \Illuminate\Contracts\Auth\Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // @esoul-slot user-traits

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'immutable_datetime',
        ];
    }
}
