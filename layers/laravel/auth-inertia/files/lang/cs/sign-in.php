<?php

declare(strict_types=1);

/*
 * Texty přihlášení (laravel/auth-inertia), česky. Stejné klíče jako v lang/en/sign-in.php (SignInLangFilesTest).
 * Hlášky validace (`confirmed`, `current_password`, `different`, ...) jsou z frameworku v angličtině, dokud projekt nepřidá
 * české překlady validace (např. balíček laravel-lang).
 */
return [
    'failed' => 'Zadané přihlašovací údaje nejsou správné.',
    'throttle' => 'Příliš mnoho pokusů o přihlášení. Zkuste to znovu za :seconds s.',
    'reset_link_sent' => 'Pokud k této e-mailové adrese existuje účet, poslali jsme na ni odkaz pro obnovení hesla.',
    'reset_link_throttle' => 'Příliš mnoho požadavků. Zkuste to znovu za :seconds s.',
    'reset_invalid' => 'Odkaz pro obnovení hesla není platný nebo vypršel. Požádejte o nový.',
    'password_reset' => 'Heslo bylo obnoveno. Můžete se přihlásit.',
    'password_changed' => 'Heslo bylo změněno.',
    'must_change_password' => 'Před pokračováním změňte heslo.',

    'ui' => [
        'login' => [
            'title' => 'Přihlášení',
            'description' => 'Zadejte e-mail a heslo.',
            'email' => 'E-mail',
            'password' => 'Heslo',
            'remember' => 'Zůstat na tomto zařízení přihlášen',
            'remember_hint' => 'Nepoužívejte na sdíleném počítači.',
            'forgot' => 'Zapomněli jste heslo?',
            'submit' => 'Přihlásit se',
        ],
        'forgot' => [
            'title' => 'Zapomenuté heslo',
            'description' => 'Zadejte svůj e-mail a pošleme vám odkaz pro nastavení nového hesla.',
            'email' => 'E-mail',
            'submit' => 'Odeslat odkaz',
            'back' => 'Zpět na přihlášení',
        ],
        'reset' => [
            'title' => 'Nové heslo',
            'email' => 'E-mail',
            'password' => 'Nové heslo',
            'password_confirmation' => 'Potvrzení nového hesla',
            'password_hint' => 'Alespoň 12 znaků.',
            'submit' => 'Nastavit heslo',
        ],
        'password' => [
            'title' => 'Změna hesla',
            'description' => 'Použijte dlouhé náhodné heslo. Změna vás odhlásí na ostatních zařízeních.',
            'forced' => 'Před pokračováním si nastavte vlastní heslo.',
            'current_password' => 'Současné heslo',
            'password' => 'Nové heslo',
            'password_confirmation' => 'Potvrzení nového hesla',
            'password_hint' => 'Alespoň 12 znaků.',
            'submit' => 'Změnit heslo',
        ],
        'dashboard' => [
            'title' => 'Přehled',
            'greeting' => 'Vítejte, :name.',
            'description' => 'Toto je první stránka přihlášené aplikace. Nahraďte ji v resources/js/pages/Dashboard.vue.',
        ],
        'layout' => [
            'skip_to_content' => 'Přeskočit na obsah',
            'user_menu' => 'Nabídka účtu',
            'signed_in_as' => 'Přihlášen jako',
            'change_password' => 'Změnit heslo',
            'sign_out' => 'Odhlásit se',
            'processing' => 'Počkejte prosím…',
        ],
    ],
];
