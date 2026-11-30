
## Sign-in

The application has a sign-in on Laravel's own session guard (no Fortify, no Sanctum). There is **no registration** and no e-mail verification: accounts are created by a person with access to the container.

Create the first user in the environment's container; the command asks for the password with hidden input (never put it in an argument), prints and mails nothing, and the password belongs in the team's password manager:

```bash
docker compose exec laravel php artisan user:create admin@example.com --name="First Admin" --admin
```

`--admin` sets `users.is_admin` (read by the addons that have an administrator, `pulse` and `ai-connector`); `--must-change-password` makes the user choose their own password at the first sign-in. The local `php artisan db:seed` creates `test@example.com` with the factory password.

| What | Where |
| --- | --- |
| `/login`, `/forgot-password`, `/reset-password/{token}`, `POST /logout` | `routes/auth.php`, `App\Infrastructure\Http\Controllers\Auth` |
| `/settings/password` (also where `must_change_password` sends a user) | `routes/settings.php`, `App\Infrastructure\Http\Controllers\Settings` |
| `/` (login for a guest, `dashboard` for a signed-in user) and `/dashboard` | `routes/web.php`, `resources/js/pages/Dashboard.vue` |
| Throttles: 5 failed logins per minute per e-mail and client address, 20 per 15 minutes per account, 30 per 10 minutes per client address across accounts; 5 reset links per minute per client and 5 per hour per address | `LoginRequest`, `PasswordResetLinkRequest` |
| The password rule (12+ characters; the leaked-password check runs in production) | `SignInServiceProvider` (`Password::defaults()`) |
| Pages, components and texts | `resources/js/pages/{auth,settings}`, `resources/js/components/sign-in`, `lang/{en,cs}/sign-in.php` |

A page of your own is a route outside `routes/auth.php` and `routes/settings.php` (add it above the `routes` slot of `routes/web.php`) inside `Route::middleware('auth')`, with a page under `resources/js/pages` that uses `AuthenticatedLayout`. Authorization (who may do what) is not part of the sign-in: add policies or gates for every route you add; `is_admin` is the only role the template knows. The session cookie is `Secure` and `HttpOnly` (`SESSION_SECURE_COOKIE=true` in `.env.example`: Chromium and Firefox accept it on `http://localhost`, a local Safari does not, set it to `false` there); name `SESSION_SECURE_COOKIE=true` in the deploy notes of the first pull request that deploys the sign-in.
