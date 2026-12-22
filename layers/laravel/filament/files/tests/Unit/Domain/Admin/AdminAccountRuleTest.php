<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Admin;

use App\Domain\Admin\AdminAccountRefusal;
use App\Domain\Admin\AdminAccountRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AdminAccountRuleTest extends TestCase
{
    /** @return iterable<string, array{0: bool, 1: bool, 2: bool, 3: AdminAccountRefusal|null}> */
    public static function roleChanges(): iterable
    {
        yield 'last administrator is demoted' => [true, false, false, AdminAccountRefusal::LastAdministrator];
        yield 'one of two administrators is demoted' => [true, false, true, null];
        yield 'last administrator stays administrator' => [true, true, false, null];
        yield 'other administrator stays administrator' => [true, true, true, null];
        yield 'user becomes administrator' => [false, true, false, null];
        yield 'user stays user' => [false, false, false, null];
        yield 'user stays user, others exist' => [false, false, true, null];
    }

    /** @return iterable<string, array{0: bool, 1: bool, 2: bool, 3: AdminAccountRefusal|null}> */
    public static function revocations(): iterable
    {
        yield 'own account, others remain' => [true, true, true, AdminAccountRefusal::OwnAccount];
        yield 'own account as the last administrator' => [true, true, false, AdminAccountRefusal::OwnAccount];
        yield 'last administrator by another account' => [false, true, false, AdminAccountRefusal::LastAdministrator];
        yield 'one of two administrators' => [false, true, true, null];
        yield 'a user who is no administrator' => [false, false, false, null];
    }

    #[DataProvider('roleChanges')]
    public function test_a_role_change_never_takes_the_last_administrator(bool $isAdministrator, bool $stays, bool $otherRemains, ?AdminAccountRefusal $expected): void
    {
        self::assertSame($expected, AdminAccountRule::refuseRoleChange($isAdministrator, $stays, $otherRemains));
    }

    #[DataProvider('revocations')]
    public function test_a_revocation_never_takes_the_own_access_or_the_last_administrator(bool $own, bool $isAdministrator, bool $otherRemains, ?AdminAccountRefusal $expected): void
    {
        self::assertSame($expected, AdminAccountRule::refuseRevocation($own, $isAdministrator, $otherRemains));
    }
}
