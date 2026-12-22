<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Resources\AdminAccounts\Pages;

use App\Infrastructure\Filament\Resources\AdminAccounts\AdminAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListAdminAccounts extends ListRecords
{
    protected static string $resource = AdminAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
