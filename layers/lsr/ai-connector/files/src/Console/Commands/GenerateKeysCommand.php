<?php

declare(strict_types=1);

namespace App\Console\Commands;

use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    'ai-connector:generate-keys',
    'Print a new set of AI connector keys as environment values',
    help: 'Prints AI_CONNECTOR_PRIVATE_KEY, AI_CONNECTOR_PUBLIC_KEY and AI_CONNECTOR_ENCRYPTION_KEY. Store them in the secret manager of the deployment; nothing is written to disk. New keys sign out every connected assistant.',
)]
final class GenerateKeysCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int {
        $key = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || ! openssl_pkey_export($key, $private)) {
            throw new RuntimeException('OpenSSL could not generate a key.');
        }
        $details = openssl_pkey_get_details($key);
        $public = is_array($details) && is_string($details['key'] ?? null) ? $details['key'] : throw new RuntimeException('OpenSSL could not export the public key.');

        $output->writeln('AI_CONNECTOR_PRIVATE_KEY="' . str_replace("\n", '\n', is_string($private) ? $private : '') . '"');
        $output->writeln('AI_CONNECTOR_PUBLIC_KEY="' . str_replace("\n", '\n', $public) . '"');
        $output->writeln('AI_CONNECTOR_ENCRYPTION_KEY=' . base64_encode(random_bytes(48)));

        return self::SUCCESS;
    }
}
