
## Sign-in

`laravel/auth-inertia` is Laravel Fortify (headless) with Inertia/Vue pages:

- Login `/login`, logout (`POST /logout`), password reset by e-mail (`/forgot-password`, `/reset-password/{token}`; the mail is Laravel's notification, Mailpit in dev) and the account page `/account` (`auth` middleware; where a user lands without an intended URL).
- Login attempts are limited by Fortify's limiter `login` (five a minute per e-mail and IP, then 429).
- Registration (`/register`) is **off**: set `AUTH_REGISTRATION_ENABLED=true` (read when `config/fortify.php` loads; `php artisan config:clear` after a change). A registered user is never an administrator.
- Create users with `php artisan user:create <email> [--name= --password= --admin]` (asks for what is missing; `--admin` sets `users.is_admin`, which is not mass assignable). Both ways go through `App\Domain\CQRS\Command\Auth\CreateUserCommand`.
- Pages are in `resources/js/pages/auth` (texts are Czech, translate them as needed) and use `AppButton`, `AppInput`, `AppLabel` from `@/design-system`; the forms post through Wayfinder form variants.
- `app/Infrastructure/Models/User.php` has the `is_admin` cast. Not for use together with `laravel/filament` (a Filament admin has its own login).
