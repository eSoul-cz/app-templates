/** The signed-in user as App\Infrastructure\Http\Middleware\HandleInertiaRequests shares it. */
export interface AuthUser {
    id: number;
    name: string;
    email: string;
    is_admin: boolean;
}

/** Props shared with every page by App\Infrastructure\Http\Middleware\HandleInertiaRequests. */
export interface SharedData {
    name: string;
    auth: {
        user: AuthUser | null;
    };
    /** Texts of the pages by group (lang/<locale>/<group>.php); read them with useTranslations(). */
    translations: Record<string, unknown>;
    [key: string]: unknown;
}
