<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Console\Commands\CreateUserCommand;
use App\Services\Auth\PasswordHasher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\AiConnector\InMemoryUsers;

#[CoversClass(CreateUserCommand::class)]
final class CreateUserCommandTest extends TestCase
{
    private InMemoryUsers $users;
    private CommandTester $tester;

    protected function setUp(): void {
        $this->users = new InMemoryUsers();
        $this->tester = new CommandTester(new CreateUserCommand($this->users, new PasswordHasher()));
    }

    #[Test]
    public function it_creates_a_user_with_an_argon2id_hash(): void {
        $this->tester->setInputs(['a long enough password']);

        $status = $this->tester->execute(['email' => 'Jana@Example.test', 'name' => 'Jana']);

        self::assertSame(0, $status);
        self::assertStringStartsWith('$argon2id$', (string) $this->users->hashOf('jana@example.test'));
        self::assertStringNotContainsString('a long enough password', $this->tester->getDisplay());
    }

    #[Test]
    public function it_refuses_a_short_password_a_bad_e_mail_and_a_duplicate(): void {
        $this->tester->setInputs(['short']);
        self::assertSame(1, $this->tester->execute(['email' => 'jana@example.test', 'name' => 'Jana']));

        self::assertSame(1, $this->tester->execute(['email' => 'not-an-email', 'name' => 'Jana']));

        $this->tester->setInputs(['a long enough password']);
        self::assertSame(0, $this->tester->execute(['email' => 'jana@example.test', 'name' => 'Jana']));
        $this->tester->setInputs(['a long enough password']);
        self::assertSame(1, $this->tester->execute(['email' => 'JANA@example.test', 'name' => 'Other']));
    }
}
