# laravel/auth-inertia: design notes

Notes for the people who maintain the layer. This file is not copied into projects (the builder copies `files/`, `merge/` and `append/` only); the part for the application is `append/README.md` ("Sign-in").

## Where it comes from

The owner decided on 2026-11-30 that every application signs in, that the sign-in is part of `laravel-inertia`, and that plemenna_kniha is the base. The generic part of its Breeze-shaped sign-in is lifted; Tomáš Drvota's earlier `laravel/auth-inertia` (Fortify, headless) is the reference for the user command, the `is_admin` migration and the shared `auth.user` prop, and is not taken over: Fortify and its provider are not needed for a session guard, and that layer overwrote `User.php`, `providers.php` and `routes/web.php` without their slots.

## Differences from plemenna_kniha (on purpose)

- A throttle **per account** (20 per 15 minutes) and one **per client address across accounts** (30 per 10 minutes, never cleared by a success) next to the per e-mail and address one (5 per minute); the guideline asks for both account and address limits.
- The browser history is encrypted by `Inertia\Middleware\EncryptHistory` in the `web` group (the template's `inertia.history.encrypt` default is off), so the key rotation of `Inertia::clearHistory()` at the sign-out has something to protect.
- A password change **ends the other sessions** (`authenticateSessions()` + `Auth::logoutOtherDevices()`) and rotates the remember token; pk keeps them signed in.
- The reset link request is throttled (per address and per client), and a reset with an unknown address says the same as one with a wrong token (pk shows the broker's "can't find a user").
- "Keep me signed in" is off by default (pk: on, 400 days).
- No registration, no e-mail verification, no profile page or account deletion, no roles (`is_admin` only), no `LegacyCompatibleBcryptHasher`, no account provisioning by mail (the guideline: passwords are never sent by e-mail), no seeded accounts.
- `user:create` takes no password argument and refuses non-interactive runs.

## Decisions

- **Variants.** Only `laravel-inertia`. `laravel-inertia-filament` signs in at Filament's `/admin/login` (and `canAccessPanel` reads `is_admin`); a second, Vue sign-in on the same table needs its own decision (who may sign in where). `laravel-lunar` has its own panel and staff model. If one of them gets the layer, list it after `laravel/filament`/`laravel/lunar` only when its `User.php` carries this layer's casts, and keep the `is_admin` migration byte for byte identical (the builder then writes one file).
- **`User.php`** is overwritten, keeping the `user-interfaces` and `user-traits` slots and the content of the base (a layer cannot add casts or a trait to a file it does not own). Casts: `is_admin`, `must_change_password`, `last_login_at`. Neither flag is mass assignable.
- **Middleware in `bootstrap/app.php`**, not in a provider: Laravel re-syncs the HTTP kernel's groups after the providers booted, so a `pushMiddlewareToGroup()` call in `boot()` is lost. The file exists in three copies now (`laravel/base`, `laravel/inertia-vue`, this layer); each keeps the `TrustProxies` replacement.
- **Locale.** The template's locale is `en` (`laravel/base`). Texts are in `lang/en/sign-in.php` and `lang/cs/sign-in.php` (the guideline: user-facing text goes through translation files); the `ui` group reaches Vue as the shared prop `translations`. Validation messages come from the framework (English) until a project adds Czech ones.
- **`user-menu` slot.** `UserMenu.vue` (the styling addon's file) carries the slot before the sign-out entry, so an addon's `inertia` layer can insert a menu entry; the current user is `usePage().props.auth.user`, e.g. `v-if="...is_admin"`. With `tailwind-shadcn` the slot is `<!-- @esoul-slot user-menu -->` and an entry is a `<Link>`; with `design-system` it is `// @esoul-slot user-menu` inside the `entries` list of the script and an entry is an object `{ id, label, run }`. Keep the line when you change the menu.
- **UI.** The layer ships the logic, the tests of the pages and the texts; the pages (`auth/*`, `settings/Password`, `Dashboard`), the layouts (`AuthLayout`, `AuthenticatedLayout`) and the account menu come with the styling addon: `design-system` composes them from the kit's components, `tailwind-shadcn` writes them in plain Tailwind with the shadcn tokens and five small components of their own (`components/sign-in`). Both keep the same props, routes and field names, so the page tests of this layer hold for either; the test of the account menu is the addon's.
- **Tests.** `SignInLangFilesTest` fails when a locale misses a key or a page asks for a text that does not exist. The vitest tests run with `happy-dom` (new dev dependency) and the page texts shown as their keys, so they hold no copy of the lang files.
