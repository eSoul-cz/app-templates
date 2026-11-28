<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Auth\PasswordHasher;
use App\Services\Auth\UserAlreadyExists;
use App\Services\Auth\UserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    'app:user:create',
    'Create a user who can sign in',
    help: 'Asks for the password without echoing it. The password is stored as an Argon2id hash. Minimum length: 12 characters.',
)]
final class CreateUserCommand extends Command
{
    public const int MIN_PASSWORD_LENGTH = 12;

    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
    ) {
        parent::__construct();
    }

    private static function text(mixed $value): string {
        return is_string($value) ? $value : '';
    }

    protected function configure(): void {
        $this->addArgument('email', InputArgument::REQUIRED, 'E-mail address (the sign-in name)');
        $this->addArgument('name', InputArgument::REQUIRED, 'Display name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim(self::text($input->getArgument('email'))));
        $name = trim(self::text($input->getArgument('name')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190 || $name === '' || mb_strlen($name) > 120) {
            $io->error('Give a valid e-mail address and a name of 1 to 120 characters.');

            return self::FAILURE;
        }

        $question = new Question('Password: ');
        $question->setHidden(true)->setHiddenFallback(false);
        $password = $io->askQuestion($question);
        if ( ! is_string($password) || mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $io->error('The password must have at least ' . self::MIN_PASSWORD_LENGTH . ' characters.');

            return self::FAILURE;
        }

        try {
            $this->users->create($email, $name, $this->hasher->hash($password));
        } catch (UserAlreadyExists) {
            $io->error('A user with this e-mail address already exists.');

            return self::FAILURE;
        }
        $io->success('User ' . $email . ' created.');

        return self::SUCCESS;
    }
}
