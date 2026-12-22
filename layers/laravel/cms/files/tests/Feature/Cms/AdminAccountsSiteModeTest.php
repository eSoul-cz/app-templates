<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Domain\Cms\SiteMode;
use App\Infrastructure\Filament\Resources\AdminAccounts\AdminAccountResource;
use App\Infrastructure\Filament\Resources\AdminAccounts\Pages\EditAdminAccount;
use App\Infrastructure\Filament\Resources\AdminAccounts\Pages\ListAdminAccounts;
use App\Infrastructure\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\InSiteMode;
use Tests\Support\Sites;
use Tests\TestCase;

/**
 * The administration accounts in `CMS_SITE_MODE=scoped`: the panel is a tenant panel, but the accounts are global. A site
 * member opens the panel without being an administrator, so `AdminAccountResource::canAccess()` is the only guard.
 */
final class AdminAccountsSiteModeTest extends TestCase
{
    use InSiteMode;

    public function test_an_administrator_manages_every_account_under_a_site(): void
    {
        $site = Sites::create('alpha');
        $admin = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create(['is_admin' => true]);
        $plain = User::factory()->create();
        $this->actingAs($admin);

        $this->get("/admin/{$site->key}/admin-accounts")->assertOk();

        Filament::setTenant($site);
        Livewire::test(ListAdminAccounts::class)
            ->assertCanSeeTableRecords([$admin, $other, $plain])
            ->callAction(TestAction::make('revokeAccess')->table($other))
            ->assertNotified(__('admin-accounts.revoked'));
        self::assertFalse($other->refresh()->is_admin);

        Livewire::test(EditAdminAccount::class, ['record' => $plain->getRouteKey()])
            ->fillForm(['name' => 'Přejmenovaný'])
            ->call('save')
            ->assertHasNoFormErrors();
        self::assertSame('Přejmenovaný', $plain->refresh()->name);
    }

    public function test_a_site_member_who_is_no_administrator_gets_403(): void
    {
        $site = Sites::create('alpha');
        $member = User::factory()->create();
        $member->sites()->attach($site);
        $other = User::factory()->create();
        $this->actingAs($member);

        $this->get("/admin/{$site->key}/pages")->assertOk();
        $this->get("/admin/{$site->key}/admin-accounts")->assertForbidden();
        $this->get("/admin/{$site->key}/admin-accounts/create")->assertForbidden();
        $this->get("/admin/{$site->key}/admin-accounts/{$other->id}/edit")->assertForbidden();
    }

    protected static function siteMode(): SiteMode
    {
        return SiteMode::Scoped;
    }
}
