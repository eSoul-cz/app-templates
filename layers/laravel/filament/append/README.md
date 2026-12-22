
## Admin panel (Filament)

The Filament panel is served at `/admin` and themed from `resources/css/filament/admin/theme.css`, a Vite entry (`pnpm build` builds it, `pnpm dev` serves it).

- Create a user with `docker compose exec laravel php artisan make:filament-user`, then give it access with `docker compose exec laravel php artisan admin:promote <email>`. Only users with `users.is_admin` set can open the panel.
- Regenerate the theme with `php artisan make:filament-theme admin --pm=pnpm`; without `--pm` Filament uses npm and creates an npm lockfile.
- **Panel language:** each user picks the panel's language in the user menu, which lists the languages of `ADMIN_LOCALES` (for example `cs,en`, `APP_LOCALE` among them) by their own names. The choice is stored in `users.locale` and set by the panel middleware `SetPanelLanguage`; without a choice, or with one the list no longer holds, the panel runs in `APP_LOCALE`. Filament's own interface follows it from Filament's translation files (a wording fix is an override in `lang/vendor/<namespace>/<locale>/`). Text the project adds to the panel follows the same locale. With an empty `ADMIN_LOCALES` the menu offers no languages.

### Administration accounts

The panel has a screen "Účty administrace" (`App\Infrastructure\Filament\Resources\AdminAccounts`) that lists every user with a yes/no "Administrátor" column, searchable by name and e-mail. An administrator creates and edits accounts there, makes an existing user an administrator with the "Administrátor" toggle, and takes the access away with the row action "Odebrat přístup". An account is never deleted: it stays in the list with its history and can be made an administrator again. Only administrators open it (`canAccess()` is explicit, so a project that adds roles keeps it to administrators).

- The changes go through the commands `CreateAdminAccountCommand`, `UpdateAdminAccountCommand` and `RevokeAdminAccessCommand`. Their handlers lock the administrators and the target and ask `App\Domain\Admin\AdminAccountRule`: at least one administrator always remains, and nobody revokes their own access. A refusal is shown as a persistent notification and nothing changes.
- A blank password on an edit leaves the password as it is; only an administrator changes a password (the panel has no profile page). The resource is not scoped to a tenant: the accounts are global in the `scoped` site mode of laravel-cms. The texts are in `lang/cs/admin-accounts.php` and `lang/en/admin-accounts.php`.
- `admin:promote <email>` stays for the first administrator of a new server, when nobody can sign in to the panel yet.
