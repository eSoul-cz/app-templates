### AI connector: Filament page

`laravel/ai-connector-filament` plugs the Filament admin into the AI connector (see "AI connector", "Plugging in a panel"):

- Admin page **Connected assistants** (`App\Infrastructure\Filament\Pages\ConnectedAssistants`, `/admin/connected-assistants`): a user lists and revokes their own assistants, whoever passes `manage-ai-connections` (default: `is_admin`) can show everybody's. It only presents; `ListAssistantConnectionsQuery` and `RevokeAssistantConnectionCommand` enforce the rules. Hidden and 404 while `AI_CONNECTOR_ENABLED` is off.
- `App\Domain\Providers\AiConnectorFilamentServiceProvider`: the gate `use-ai-connector` is `User::canAccessPanel()` of the admin panel, and the login route of the consent screen is `filament.admin.auth.login`.
- `app/Infrastructure/Models/User.php` is this layer's: the Filament user plus Passport's `HasApiTokens` and `OAuthenticatable` (re-sync it when `laravel/filament` changes `User`).
