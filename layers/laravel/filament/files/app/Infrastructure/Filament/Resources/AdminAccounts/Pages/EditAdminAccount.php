<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Resources\AdminAccounts\Pages;

use App\Domain\Admin\AdminAccountRefused;
use App\Domain\CQRS\Command\Admin\UpdateAdminAccountCommand;
use App\Infrastructure\Filament\Resources\AdminAccounts\AdminAccountResource;
use App\Infrastructure\Models\User;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use LogicException;

final class EditAdminAccount extends EditRecord
{
    protected static string $resource = AdminAccountResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if ( ! $record instanceof User) {
            throw new LogicException('The account form edits a user.');
        }

        try {
            CommandBus::dispatch(new UpdateAdminAccountCommand(
                $record->id,
                is_string($data['name'] ?? null) ? $data['name'] : '',
                is_string($data['email'] ?? null) ? $data['email'] : '',
                ($data['is_admin'] ?? false) === true,
                is_string($data['password'] ?? null) ? $data['password'] : null,
            ));
        } catch (AdminAccountRefused $refused) {
            AdminAccountResource::reject($refused, __('admin-accounts.refused.save'));
        }

        $record->refresh();

        // Changing one's own password would sign the session out (AuthenticateSession compares the hash); Filament's
        // EditProfile refreshes it the same way.
        if (is_string($data['password'] ?? null) && $record->is(Filament::auth()->user())) {
            session()->put(['password_hash_' . Filament::getAuthGuard() => $record->getAuthPassword()]);
        }

        return $record;
    }
}
