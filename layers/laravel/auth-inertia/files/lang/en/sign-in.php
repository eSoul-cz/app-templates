<?php

declare(strict_types=1);

/*
 * Texts of the sign-in (laravel/auth-inertia). The top-level keys are the answers of the server; `ui` is the text of
 * the Vue pages, which receive it as the shared prop `translations['sign-in']` (resources/js/composables/useTranslations.ts).
 * Every locale file has the same keys (SignInLangFilesTest).
 */
return [
    'failed' => 'These credentials do not match our records.',
    'throttle' => 'Too many sign-in attempts. Please try again in :seconds seconds.',
    'reset_link_sent' => 'If an account exists for this email address, we have sent a link to reset the password.',
    'reset_link_throttle' => 'Too many requests. Please try again in :seconds seconds.',
    'reset_invalid' => 'This password reset link is invalid or has expired. Request a new one.',
    'password_reset' => 'Your password has been reset. You can sign in now.',
    'password_changed' => 'Your password has been updated.',
    'must_change_password' => 'Change your password before you continue.',

    'ui' => [
        'login' => [
            'title' => 'Sign in',
            'description' => 'Enter your email address and password.',
            'email' => 'Email',
            'password' => 'Password',
            'remember' => 'Keep me signed in on this device',
            'remember_hint' => 'Do not use this on a shared computer.',
            'forgot' => 'Forgot your password?',
            'submit' => 'Sign in',
        ],
        'forgot' => [
            'title' => 'Forgot your password?',
            'description' => 'Enter your email address and we will send you a link to choose a new password.',
            'email' => 'Email',
            'submit' => 'Send the reset link',
            'back' => 'Back to sign in',
        ],
        'reset' => [
            'title' => 'Choose a new password',
            'email' => 'Email',
            'password' => 'New password',
            'password_confirmation' => 'Confirm the new password',
            'password_hint' => 'At least 12 characters.',
            'submit' => 'Reset the password',
        ],
        'password' => [
            'title' => 'Change password',
            'description' => 'Use a long, random password. Changing it signs you out on your other devices.',
            'forced' => 'Choose your own password before you continue.',
            'current_password' => 'Current password',
            'password' => 'New password',
            'password_confirmation' => 'Confirm the new password',
            'password_hint' => 'At least 12 characters.',
            'submit' => 'Update the password',
        ],
        'dashboard' => [
            'title' => 'Dashboard',
            'greeting' => 'Welcome, :name.',
            'description' => 'This is the first page of the signed-in application. Replace it in resources/js/pages/Dashboard.vue.',
        ],
        'layout' => [
            'skip_to_content' => 'Skip to the content',
            'user_menu' => 'Account menu',
            'signed_in_as' => 'Signed in as',
            'change_password' => 'Change password',
            'sign_out' => 'Sign out',
            'processing' => 'Please wait…',
        ],
    ],
];
