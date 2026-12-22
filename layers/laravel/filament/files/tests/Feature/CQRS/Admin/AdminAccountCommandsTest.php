<?php

declare(strict_types=1);

namespace Tests\Feature\CQRS\Admin;

use App\Domain\Admin\AdminAccountRefusal;
use App\Domain\Admin\AdminAccountRefused;
use App\Domain\CQRS\Command\Admin\CreateAdminAccountCommand;
use App\Domain\CQRS\Command\Admin\RevokeAdminAccessCommand;
use App\Domain\CQRS\Command\Admin\UpdateAdminAccountCommand;
use App\Infrastructure\Models\User;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class AdminAccountCommandsTest extends TestCase
{
    public function test_create_stores_an_administrator_or_a_plain_user_with_a_hashed_password(): void
    {
        $adminId = CommandBus::dispatch(new CreateAdminAccountCommand('Ada', 'ada@example.test', true, 'Tajne-Heslo-123'));
        $plainId = CommandBus::dispatch(new CreateAdminAccountCommand('Bob', 'bob@example.test', false, 'Tajne-Heslo-123'));

        $admin = User::query()->findOrFail($adminId);
        self::assertTrue($admin->is_admin);
        self::assertNotSame('Tajne-Heslo-123', $admin->password);
        self::assertTrue(Hash::check('Tajne-Heslo-123', $admin->password));
        self::assertFalse(User::query()->findOrFail($plainId)->is_admin);
    }

    public function test_the_admin_flag_stays_out_of_mass_assignment(): void
    {
        $user = User::query()->create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'secret-123', 'is_admin' => true]);

        self::assertFalse($user->refresh()->is_admin);
    }

    public function test_update_keeps_the_password_when_blank_and_changes_it_when_given(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $hash = $user->password;

        CommandBus::dispatch(new UpdateAdminAccountCommand($user->id, 'Nové', 'nove@example.test', true, ''));
        CommandBus::dispatch(new UpdateAdminAccountCommand($user->id, 'Nové', 'nove@example.test', true, null));
        self::assertSame($hash, $user->refresh()->password);
        self::assertSame('Nové', $user->name);

        CommandBus::dispatch(new UpdateAdminAccountCommand($user->id, 'Nové', 'nove@example.test', true, 'Jine-Heslo-456'));
        self::assertTrue(Hash::check('Jine-Heslo-456', $user->refresh()->password));
    }

    public function test_update_makes_a_user_an_administrator_and_demotes_one_of_two(): void
    {
        $first = User::factory()->create(['is_admin' => true]);
        $second = User::factory()->create();

        CommandBus::dispatch(new UpdateAdminAccountCommand($second->id, $second->name, $second->email, true));
        self::assertTrue($second->refresh()->is_admin);

        CommandBus::dispatch(new UpdateAdminAccountCommand($first->id, $first->name, $first->email, false));
        self::assertFalse($first->refresh()->is_admin);
    }

    public function test_update_refuses_to_demote_the_last_administrator_and_changes_nothing(): void
    {
        $last = User::factory()->create(['is_admin' => true]);
        $name = $last->name;

        try {
            CommandBus::dispatch(new UpdateAdminAccountCommand($last->id, 'Změna', 'zmena@example.test', false, 'Jine-Heslo-456'));
            self::fail('The last administrator was demoted.');
        } catch (AdminAccountRefused $refused) {
            self::assertSame(AdminAccountRefusal::LastAdministrator, $refused->refusal);
        }

        $last->refresh();
        self::assertTrue($last->is_admin);
        self::assertSame($name, $last->name);
    }

    public function test_update_of_an_unknown_id_is_not_found(): void
    {
        $this->expectException(ModelNotFoundException::class);

        CommandBus::dispatch(new UpdateAdminAccountCommand(999999, 'X', 'x@example.test', false));
    }

    public function test_revoke_refuses_the_own_access_and_the_last_administrator(): void
    {
        $last = User::factory()->create(['is_admin' => true]);
        $plain = User::factory()->create();

        try {
            CommandBus::dispatch(new RevokeAdminAccessCommand($last->id, $last->id));
            self::fail('The own access was revoked.');
        } catch (AdminAccountRefused $refused) {
            self::assertSame(AdminAccountRefusal::OwnAccount, $refused->refusal);
        }

        try {
            CommandBus::dispatch(new RevokeAdminAccessCommand($last->id, $plain->id));
            self::fail('The last administrator lost the access.');
        } catch (AdminAccountRefused $refused) {
            self::assertSame(AdminAccountRefusal::LastAdministrator, $refused->refusal);
        }

        self::assertTrue($last->refresh()->is_admin);
    }

    public function test_revoke_keeps_the_row_and_clears_the_admin_flag_of_another_administrator(): void
    {
        $actor = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create(['is_admin' => true]);

        CommandBus::dispatch(new RevokeAdminAccessCommand($other->id, $actor->id));

        $this->assertModelExists($other);
        self::assertFalse($other->refresh()->is_admin);
        self::assertTrue($actor->refresh()->is_admin);
    }

    public function test_revoke_of_an_account_without_access_changes_nothing(): void
    {
        $actor = User::factory()->create(['is_admin' => true]);
        $plain = User::factory()->create();

        CommandBus::dispatch(new RevokeAdminAccessCommand($plain->id, $actor->id));

        $this->assertModelExists($plain);
        self::assertFalse($plain->refresh()->is_admin);
    }

    public function test_revoke_of_an_unknown_id_is_not_found(): void
    {
        $this->expectException(ModelNotFoundException::class);

        CommandBus::dispatch(new RevokeAdminAccessCommand(999999, 1));
    }
}
