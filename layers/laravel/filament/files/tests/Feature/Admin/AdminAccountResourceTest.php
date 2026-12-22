<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Infrastructure\Filament\Resources\AdminAccounts\AdminAccountResource;
use App\Infrastructure\Filament\Resources\AdminAccounts\Pages\CreateAdminAccount;
use App\Infrastructure\Filament\Resources\AdminAccounts\Pages\EditAdminAccount;
use App\Infrastructure\Filament\Resources\AdminAccounts\Pages\ListAdminAccounts;
use App\Infrastructure\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

final class AdminAccountResourceTest extends TestCase
{
    public function test_a_user_without_the_admin_flag_gets_403(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(AdminAccountResource::getUrl('index'))->assertForbidden();
        $this->get(AdminAccountResource::getUrl('create'))->assertForbidden();
    }

    public function test_an_administrator_sees_every_user(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $plain = User::factory()->create();
        $this->actingAs($admin);

        $this->get(AdminAccountResource::getUrl('index'))->assertOk();

        Livewire::test(ListAdminAccounts::class)
            ->assertCanSeeTableRecords([$admin, $plain])
            ->assertSee([$admin->name, $admin->email, $plain->email]);
    }

    public function test_the_create_form_stores_the_account_through_the_command(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(CreateAdminAccount::class)
            ->fillForm(['name' => 'Nový', 'email' => 'novy@example.test', 'is_admin' => true, 'password' => 'Tajne-Heslo-123'])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::query()->where('email', 'novy@example.test')->firstOrFail();
        self::assertTrue($created->is_admin);
        self::assertTrue(Hash::check('Tajne-Heslo-123', $created->password));
    }

    public function test_the_edit_form_makes_a_user_an_administrator_and_keeps_a_blank_password(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $user = User::factory()->create();
        $hash = $user->password;

        Livewire::test(EditAdminAccount::class, ['record' => $user->getRouteKey()])
            ->fillForm(['is_admin' => true, 'password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();
        self::assertTrue($user->is_admin);
        self::assertSame($hash, $user->password);
    }

    public function test_revoking_access_keeps_the_row_and_the_own_access_is_refused(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create(['is_admin' => true]);
        $plain = User::factory()->create();
        $this->actingAs($admin);

        $list = Livewire::test(ListAdminAccounts::class);
        $list->assertActionHidden(TestAction::make('revokeAccess')->table($plain));
        $list->callAction(TestAction::make('revokeAccess')->table($other))->assertNotified(__('admin-accounts.revoked'));
        self::assertFalse($other->refresh()->is_admin);
        $list->assertCanSeeTableRecords([$other]);

        Livewire::test(ListAdminAccounts::class)
            ->callAction(TestAction::make('revokeAccess')->table($admin))
            ->assertNotified(__('admin-accounts.refused.revoke'));
        self::assertTrue($admin->refresh()->is_admin);
    }

    public function test_changing_the_own_password_keeps_the_session(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        // The first request stores the password hash in the session, as a real sign-in does.
        $this->get('/admin')->assertOk();

        Livewire::test(EditAdminAccount::class, ['record' => $admin->getRouteKey()])
            ->fillForm(['password' => 'Nove-Heslo-4567'])
            ->call('save')
            ->assertHasNoFormErrors();

        // A real request loads the user again; the test's guard would still hold the old hash.
        $this->actingAs($admin->refresh())->get('/admin')->assertOk();
    }
}
