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
        'password_create' => 'Heslo sdělte majiteli účtu; po přihlášení si ho může změnit.',
        'password_edit' => 'Vyplňte jen při změně hesla.',
    ],
    'actions' => [
        'delete' => 'Smazat',
    ],
    'deleted' => 'Účet byl smazán',
    'refused' => [
        'delete' => 'Účet nelze smazat',
        'save' => 'Účet nelze uložit',
        'last_administrator' => 'V administraci musí zůstat aspoň jeden administrátor.',
        'own_account' => 'Vlastní účet smazat nelze.',
    ],
];
