<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Resources\AdminAccounts;

use App\Domain\Admin\AdminAccountRefusal;
use App\Domain\Admin\AdminAccountRefused;
use App\Domain\CQRS\Command\Admin\RevokeAdminAccessCommand;
use App\Infrastructure\Filament\Resources\AdminAccounts\Pages\CreateAdminAccount;
use App\Infrastructure\Filament\Resources\AdminAccounts\Pages\EditAdminAccount;
use App\Infrastructure\Filament\Resources\AdminAccounts\Pages\ListAdminAccounts;
use App\Infrastructure\Models\User;
use BackedEnum;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;

/**
 * The accounts of the administration: every user, with the administrator flag. An administrator creates, edits and
 * revokes their access (nothing is deleted) through the commands, which also keep the last administrator (and one's own account) safe. Making an
 * existing user an administrator is an edit of this flag.
 */
final class AdminAccountResource extends Resource
{
    protected static ?string $model = User::class;

    /** The accounts are global, not per site: laravel-cms in the `scoped` site mode has a tenant panel, and a tenant scope would break every User query. */
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $recordTitleAttribute = 'name';

    /** Explicit, so a project that adds roles to the panel keeps this screen to administrators. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_admin;
    }

    public static function getNavigationLabel(): string
    {
        return __('admin-accounts.plural');
    }

    public static function getModelLabel(): string
    {
        return __('admin-accounts.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin-accounts.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('admin-accounts.fields.name'))->required()->maxLength(255),
            TextInput::make('email')->label(__('admin-accounts.fields.email'))->email()->required()->maxLength(255)->unique(ignoreRecord: true),
            Toggle::make('is_admin')
                ->label(__('admin-accounts.fields.administrator'))
                ->helperText(__('admin-accounts.help.administrator')),
            TextInput::make('password')
                ->label(__('admin-accounts.fields.password'))
                ->password()
                ->revealable()
                ->autocomplete('new-password')
                ->rule(Password::default())
                ->required(static fn (string $operation): bool => $operation === 'create')
                // Left blank on an edit, the password stays.
                ->dehydrated(static fn (?string $state): bool => filled($state))
                ->helperText(static fn (string $operation): string => $operation === 'edit' ? __('admin-accounts.help.password_edit') : __('admin-accounts.help.password_create')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('admin-accounts.fields.name'))->searchable()->sortable(),
                TextColumn::make('email')->label(__('admin-accounts.fields.email'))->searchable()->sortable(),
                IconColumn::make('is_admin')->label(__('admin-accounts.fields.administrator'))->boolean(),
            ])
            ->defaultSort(static fn (Builder $query): Builder => $query->orderBy('name')->orderBy('id'))
            ->recordActions([
                EditAction::make(),
                Action::make('revokeAccess')
                    ->label(__('admin-accounts.actions.revoke'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('admin-accounts.revoke_description'))
                    ->visible(static fn (User $record): bool => $record->is_admin)
                    ->action(static function (User $record): void {
                        try {
                            CommandBus::dispatch(new RevokeAdminAccessCommand($record->id, (int) auth()->id()));
                        } catch (AdminAccountRefused $refused) {
                            self::reject($refused, __('admin-accounts.refused.revoke'));
                        }

                        Notification::make()->success()->title(__('admin-accounts.revoked'))->send();
                    }),
            ]);
    }

    /** Tells the administrator why the command refused and stops the action, like `halt()` does. */
    public static function reject(AdminAccountRefused $refused, string $title): never
    {
        $body = match ($refused->refusal) {
            AdminAccountRefusal::LastAdministrator => __('admin-accounts.refused.last_administrator'),
            AdminAccountRefusal::OwnAccount => __('admin-accounts.refused.own_account'),
        };

        Notification::make()->danger()->title($title)->body($body)->persistent()->send();

        throw new Halt();
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListAdminAccounts::route('/'),
            'create' => CreateAdminAccount::route('/create'),
            'edit' => EditAdminAccount::route('/{record}/edit'),
        ];
    }
}
