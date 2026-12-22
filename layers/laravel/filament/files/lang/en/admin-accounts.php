<?php

declare(strict_types=1);

return [
    'singular' => 'administration account',
    'plural' => 'Administration accounts',
    'fields' => [
        'name' => 'Name',
        'email' => 'E-mail',
        'administrator' => 'Administrator',
        'password' => 'Password',
    ],
    'help' => [
        'administrator' => 'An administrator can sign in to the administration and manage these accounts.',
        'password_create' => 'Give the password to the account owner; only an administrator can change it, when editing the account.',
        'password_edit' => 'Fill in only to change the password.',
    ],
    'actions' => [
        'revoke' => 'Revoke access',
    ],
    'revoke_description' => 'The account stays with its history but can no longer sign in to the administration.',
    'revoked' => 'Access was revoked',
    'refused' => [
        'revoke' => 'Access cannot be revoked',
        'save' => 'The account cannot be saved',
        'last_administrator' => 'At least one administrator must remain.',
        'own_account' => 'You cannot revoke your own access.',
    ],
];
