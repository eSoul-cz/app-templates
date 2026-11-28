/** Props shared with every page by App\Infrastructure\Http\Middleware\HandleInertiaRequests. */
export interface SharedData {
    name: string;
    auth: {
        user: { name: string; email: string; is_admin: boolean } | null;
    };
    /** `status` is Fortify's session message (reset link sent, password reset). */
    flash: {
        status: string | null;
    };
    /** Set by laravel/ai-connector-inertia while the connector is switched on. */
    connectedAssistantsUrl?: string | null;
    [key: string]: unknown;
}
