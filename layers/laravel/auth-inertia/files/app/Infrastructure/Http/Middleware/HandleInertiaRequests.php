<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Define the props that are shared by default with every page.
     *
     * `auth.user` is the signed-in user (never the password or the remember token); `translations` holds the
     * texts the Vue pages show, from lang/<locale>/sign-in.php (see resources/js/composables/useTranslations.ts).
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user instanceof User ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_admin' => $user->is_admin,
                ] : null,
            ],
            'translations' => [
                'sign-in' => trans('sign-in.ui'),
            ],
            // @esoul-slot inertia-shared-props
        ];
    }
}
