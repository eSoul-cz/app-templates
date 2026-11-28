<?php

declare(strict_types=1);

namespace App\Services\Ui;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Texts of the sign-in, the consent screen and the "Connected assistants" page in Czech and English. The language is the
 * first of cs / en in `Accept-Language` (Czech when the header names neither); the strings travel to the Vue pages as props.
 */
final class Messages
{
    public const string DEFAULT_LOCALE = 'cs';

    /** @var array<string, array<string, array<string, string>>> */
    private const array CATALOG = [
        'cs' => [
            'login' => [
                'title'    => 'Přihlášení',
                'email'    => 'E-mail',
                'password' => 'Heslo',
                'submit'   => 'Přihlásit se',
                'invalid'  => 'E-mail nebo heslo nesedí.',
                'throttled' => 'Příliš mnoho pokusů. Zkuste to znovu za několik minut.',
            ],
            'consent' => [
                'title'          => 'Připojit asistenta',
                'intro'          => '{client} žádá o přístup k aplikaci {app} jako vy. Asistent smí jen to, co smíte vy, a vy můžete přístup kdykoli zrušit.',
                'allow'          => 'Povolit',
                'deny'           => 'Zamítnout',
                'content:read'   => 'Číst obsah (jen čtení, nic nemění).',
                'content:write'  => 'Upravovat obsah (změny jsou podepsané vámi a zapisují se do auditního záznamu).',
                'signed_in_as'   => 'Přihlášen jako %s',
            ],
            'connections' => [
                'title'     => 'Připojení asistenti',
                'empty'     => 'Zatím nemáte připojeného žádného asistenta.',
                'revoke'    => 'Zrušit přístup',
                'connected' => 'Připojeno',
                'last_used' => 'Naposledy použito',
                'never'     => 'zatím nepoužito',
                'scopes'    => 'Oprávnění',
                'logout'    => 'Odhlásit se',
            ],
        ],
        'en' => [
            'login' => [
                'title'    => 'Sign in',
                'email'    => 'E-mail',
                'password' => 'Password',
                'submit'   => 'Sign in',
                'invalid'  => 'The e-mail or the password is wrong.',
                'throttled' => 'Too many attempts. Try again in a few minutes.',
            ],
            'consent' => [
                'title'          => 'Connect an assistant',
                'intro'          => '{client} asks for access to {app} as you. The assistant may do only what you may do, and you can revoke access at any time.',
                'allow'          => 'Allow',
                'deny'           => 'Deny',
                'content:read'   => 'Read content (read only, changes nothing).',
                'content:write'  => 'Change content (changes are made as you and written to the audit log).',
                'signed_in_as'   => 'Signed in as %s',
            ],
            'connections' => [
                'title'     => 'Connected assistants',
                'empty'     => 'You have not connected any assistant yet.',
                'revoke'    => 'Revoke access',
                'connected' => 'Connected',
                'last_used' => 'Last used',
                'never'     => 'not used yet',
                'scopes'    => 'Permissions',
                'logout'    => 'Sign out',
            ],
        ],
    ];

    public static function locale(ServerRequestInterface $request): string {
        foreach (explode(',', $request->getHeaderLine('Accept-Language')) as $part) {
            $tag = strtolower(substr(trim(explode(';', $part)[0]), 0, 2));
            if (isset(self::CATALOG[$tag])) {
                return $tag;
            }
        }

        return self::DEFAULT_LOCALE;
    }

    /** @return array<string, string> */
    public static function group(string $locale, string $group): array {
        return self::CATALOG[$locale][$group] ?? self::CATALOG[self::DEFAULT_LOCALE][$group] ?? [];
    }
}
