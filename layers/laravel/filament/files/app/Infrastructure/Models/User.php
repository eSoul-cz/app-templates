<?php

declare(strict_types=1);

namespace App\Infrastructure\Models;

use App\Domain\Providers\Filament\AdminPanelProvider;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property bool $is_admin may open the admin panel and manage its accounts; set by the admin-accounts commands and `admin:promote`
 * @property ?string $locale the language of the admin panel the user chose (App\Infrastructure\Filament\PanelLanguage)
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable implements
    // @esoul-slot user-interfaces
    FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // @esoul-slot user-traits

    /**
     * Only administrators may open the admin panel. `is_admin` is deliberately not mass assignable;
     * the admin-accounts commands (App\Domain\CQRS\Command\Admin) set it, and `php artisan admin:promote <email>`
     * for the first administrator of a new server.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === AdminPanelProvider::PANEL_ID && $this->is_admin;
    }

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
        ];
    }
}
