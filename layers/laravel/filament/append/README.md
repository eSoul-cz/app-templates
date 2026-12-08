
## Admin panel (Filament)

The Filament panel is served at `/admin` and themed from `resources/css/filament/admin/theme.css`, a Vite entry (`pnpm build` builds it, `pnpm dev` serves it).

- Create a user with `docker compose exec laravel php artisan make:filament-user`, then give it access with `docker compose exec laravel php artisan admin:promote <email>`. Only users with `users.is_admin` set can open the panel.
- Regenerate the theme with `php artisan make:filament-theme admin --pm=pnpm`; without `--pm` Filament uses npm and creates an npm lockfile.
- **Panel language:** each user picks the panel's language in the user menu, which lists the languages of `ADMIN_LOCALES` (for example `cs,en`, `APP_LOCALE` among them) by their own names. The choice is stored in `users.locale` and set by the panel middleware `SetPanelLanguage`; without a choice, or with one the list no longer holds, the panel runs in `APP_LOCALE`. Filament's own interface follows it from Filament's translation files (a wording fix is an override in `lang/vendor/<namespace>/<locale>/`). Text the project adds to the panel follows the same locale. With an empty `ADMIN_LOCALES` the menu offers no languages.
