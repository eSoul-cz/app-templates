<?php

declare(strict_types=1);

return [
    'singular' => 'účet administrace',
    'plural' => 'Účty administrace',
    'fields' => [
        'name' => 'Jméno',
        'email' => 'E-mail',
        'administrator' => 'Administrátor',
        'password' => 'Heslo',
    ],
    'help' => [
        'administrator' => 'Administrátor se může přihlásit do administrace a spravovat tyto účty.',
        'password_create' => 'Heslo sdělte majiteli účtu; změnit ho může jen administrátor při úpravě účtu.',
        'password_edit' => 'Vyplňte jen při změně hesla.',
    ],
    'actions' => [
        'revoke' => 'Odebrat přístup',
    ],
    'revoke_description' => 'Účet zůstane v systému se svou historií, ale už se nebude moci přihlásit do administrace.',
    'revoked' => 'Přístup byl odebrán',
    'refused' => [
        'revoke' => 'Přístup nelze odebrat',
        'save' => 'Účet nelze uložit',
        'last_administrator' => 'V administraci musí zůstat aspoň jeden administrátor.',
        'own_account' => 'Vlastní přístup odebrat nelze.',
    ],
];
