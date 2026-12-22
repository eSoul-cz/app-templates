<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Domain\Cms\SiteMode;
use App\Infrastructure\Filament\Resources\AdminAccounts\AdminAccountResource;
use App\Infrastructure\Models\User;
use Tests\Support\InSiteMode;
use Tests\Support\Sites;
use Tests\TestCase;

/** A site member opens the panel without being an administrator (`canAccessPanel`), so `canAccess()` of the resource is the only guard. */
final class AdminAccountsSharedModeTest extends TestCase
{
    use InSiteMode;

    public function test_a_site_member_who_is_no_administrator_gets_403(): void
    {
        $member = User::factory()->create();
        $member->sites()->attach(Sites::create('alpha'));
        $other = User::factory()->create();
        $this->actingAs($member);

        $this->get('/admin')->assertOk();
        $this->get(AdminAccountResource::getUrl('index'))->assertForbidden();
        $this->get(AdminAccountResource::getUrl('create'))->assertForbidden();
        $this->get(AdminAccountResource::getUrl('edit', ['record' => $other]))->assertForbidden();
    }

    protected static function siteMode(): SiteMode
    {
        return SiteMode::Shared;
    }
}
