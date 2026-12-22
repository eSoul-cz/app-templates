<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Resources\AdminAccounts\Pages;

use App\Domain\CQRS\Command\Admin\CreateAdminAccountCommand;
use App\Infrastructure\Filament\Resources\AdminAccounts\AdminAccountResource;
use App\Infrastructure\Models\User;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

final class CreateAdminAccount extends CreateRecord
{
    protected static string $resource = AdminAccountResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        $id = CommandBus::dispatch(new CreateAdminAccountCommand(
            is_string($data['name'] ?? null) ? $data['name'] : '',
            is_string($data['email'] ?? null) ? $data['email'] : '',
            ($data['is_admin'] ?? false) === true,
            is_string($data['password'] ?? null) ? $data['password'] : '',
        ));

        return User::query()->findOrFail($id);
    }
}
