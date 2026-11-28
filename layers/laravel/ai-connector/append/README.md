
## AI connector (Claude and ChatGPT)

A client connects **their own Claude or ChatGPT** to the application as a *custom connector*: a remote MCP server (Streamable HTTP) at `https://<domain>/mcp`. The user signs in with their account of the application's panel (the admin) and approves on a consent screen; from then on the assistant acts **as that user**, with the same rights and nothing more. The layer follows ADR-0004; it ships one tool (`whoami`) and the base for the domain tools of other layers.

### Switching it on

- `AI_CONNECTOR_ENABLED=true` (config `ai-connector.enabled`, **off by default**). Off: `/mcp`, `/oauth/*`, `/.well-known/oauth-*` and the admin page answer 404 and the navigation entry is hidden. Switch it on per environment, on purpose.
- **Passport keys are a deploy secret** and never committed. Generate them once per environment with `php artisan passport:keys` and keep them in 1Password (`app-secrets-in-1password`), then provide them to the container as `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY` (the content of the two files; multi-line values in double quotes with `\n`). Without these variables Passport reads `storage/oauth-private.key` and `storage/oauth-public.key`, which are gitignored. Rotating the keys signs every assistant out.
- Run the migrations (`php artisan migrate`): the layer ships the Passport tables (`oauth_*`) and `ai_tool_calls` itself, so do not run `passport:install` or publish Passport's migrations.
- Serve the application over HTTPS on a public host: claude.ai and ChatGPT call the connector from their servers, so `localhost` cannot be connected from them. `AI_CONNECTOR_REDIRECT_DOMAINS` lists where dynamic client registration may send the user back (default: Claude and ChatGPT); never `*`.
- The consent screen and the admin page are in Czech and English; they follow `APP_LOCALE` (`cs` for a Czech client). `docs/client/ai-connector.md` is the client guide template (placeholders `{{...}}`); fill it in, and a project whose tools return personal data records in its ADR who the data controller is and which fields a tool returns.

### How it works

| Part | Where |
| --- | --- |
| MCP server `/mcp` (POST), behind `auth:api` (Passport), the admin gate and a rate limit per token (`AI_CONNECTOR_RATE_LIMIT`, default 60 a minute) | `routes/ai-connector.php`, `App\Infrastructure\Mcp\Servers\ConnectorServer` |
| OAuth 2.1 (authorization code with PKCE, refresh tokens; access tokens live 60 minutes, refresh tokens 30 days): `/oauth/authorize`, `/oauth/token`, dynamic client registration `/oauth/register`, discovery `/.well-known/oauth-protected-resource` and `/.well-known/oauth-authorization-server` | `routes/ai-connector.php` (Passport's own routes are switched off so that the global switch covers them), `DiscoveryController`, `RegisterClientController` |
| Scopes `content:read` and `content:write` (a request without a scope gets both) | `App\Domain\AiConnector\ConnectorScope` |
| Consent screen | `resources/views/ai-connector/authorize.blade.php`, `lang/{cs,en}/ai-connector.php` |
| Audit log: every tool call (user, OAuth client, tool, arguments with sensitive values redacted and long strings cut, status, time, duration) | contract `App\Application\Contract\AiConnector\ToolCallAuditLog`, adapter `App\Infrastructure\AiConnector\EloquentToolCallAuditLog`, table `ai_tool_calls`, `App\Domain\AiConnector\ArgumentRedactor` |
| Listing and revoking: a user lists and revokes their own connections, whoever passes the gate `manage-ai-connections` all of them; revoking ends access and refresh tokens at once. The page itself belongs to the panel layer (Filament: `ConnectedAssistants`) | query `ListAssistantConnectionsQuery`, command `RevokeAssistantConnectionCommand` |

Only whoever the gate `use-ai-connector` allows (config `ai-connector.gate`; default: the `is_admin` attribute, the panel layer redefines it, in Filament: whoever may open the admin panel) can approve a connection, and a token stops working as soon as its user loses that right (`App\Infrastructure\Http\Middleware\EnsureUserMayConnect`).

### Writing a tool (the convention)

A domain tool belongs to the layer or the module that owns the domain and extends `App\Infrastructure\Mcp\Tools\ConnectorTool`; add it to `$tools` of `ConnectorServer`, or, from another layer, append its class to the config key `ai-connector.tools` in that layer's service provider (`ConnectorServer::boot()` merges it).

1. **Declare the scope** in `requiredScope()` (`ConnectorScope::ContentRead` for a tool that only reads, `ContentWrite` for one that changes data). `ConnectorTool::handle()` is final: it takes the user from the access token, refuses a token without the scope, runs `execute()` and writes the audit row (also for a refused or failed call). A tool never writes the audit log itself and never touches a model.
2. **Act as the user.** `execute(Request $request, User $user)` calls an Application **command or query** through the bus and passes the user (queries return only what that user may see; commands carry the acting user). Input is validated the way the admin form validates it (`$request->validate([...])`, the same rules or the same form-request rules).
3. **Ask the same policies as the admin.** Call `$this->authorizeFor($user, 'update', $page)`; it uses the gate and policies the admin uses, and a refusal ends the call as `denied`. Do not repeat a permission condition in the tool.
4. **Never, in any project**, as a tool: change code, templates, configuration or deployment; manage users, roles or permissions; delete data permanently; run a raw query; reach another system on the client's behalf. Return the minimal fields a task needs: what a tool returns is sent to the client's AI provider.
5. **Test it**: the scope refusal (a token without it), the policy refusal (a user who may not), the success, and the audit row; `tests/Feature/AiConnector/AiConnectorTestCase` walks the whole OAuth flow (`connectAssistant()`, `callTool()`).

### Plugging in a panel

The layer is framework-neutral. An admin panel plugs in with a **panel layer** that comes after it in the variant (Filament: `laravel/ai-connector-filament`; Lunar and Inertia/Vue next). The panel layer provides:

1. **The user model**: `app/Infrastructure/Models/User.php` (or the model of the panel's guard) implements `Laravel\Passport\Contracts\OAuthenticatable` and uses `Laravel\Passport\HasApiTokens`. This core does **not** overwrite `User`: the panel layer owns it, because only it knows the panel's own interfaces (Filament: `FilamentUser`). A variant without Filament ships its own `User` in its panel layer.
2. **The provider** for the tokens: `config('ai-connector.user_provider')` (`AI_CONNECTOR_USER_PROVIDER`, default `users`) names the entry of `config/auth.php` `providers`; the core registers the Passport guard `api` on it unless `config/auth.php` has one. A panel with its own guard (Lunar staff) sets another provider here.
3. **The login route**: `config('ai-connector.login_route')` (`AI_CONNECTOR_LOGIN_ROUTE`, default the route `login`) is where a guest of the consent screen goes; it must come back to the intended URL after sign-in. Set it from the panel layer's provider `register()` when the config is null.
4. **The gates**, redefined in the panel layer's provider `boot()` (registered after `AiConnectorServiceProvider`): `config('ai-connector.gate')` (default `use-ai-connector`: who may approve a connection and keep using it) and `config('ai-connector.manage_gate')` (default `manage-ai-connections`: who lists and revokes the connections of others). The defaults test the `is_admin` attribute.
5. **A page that lists and revokes**: dispatches `ListAssistantConnectionsQuery` and `RevokeAssistantConnectionCommand` (they enforce own versus all; the page only presents), is hidden and answers 404 while `ai-connector.enabled` is off, and uses the `ai-connector.page.*` strings of the core.
6. **`bootstrap/providers.php`**: the panel layer overwrites the list with `AppServiceProvider`, the panel's providers, `AiConnectorServiceProvider` and its own provider, in this order. A layer after it that owns the list (`laravel/cms`, `laravel/cms-ai`) repeats them.

The core tests (`tests/Feature/AiConnector`) assume the default gates and a `users.is_admin` column; `PanelContractTest` proves that a configured gate and login route are honoured.

### Notes

- The layer overwrites `bootstrap/providers.php` (`AiConnectorServiceProvider`); the last layer of a variant owns the provider list: the panel layer, and in `laravel-cms` the CMS layers, which register the provider when this layer is present. The `User` model is the panel layer's (see above).
- Passport's guard `api` is added by the provider when `config/auth.php` has none, on the provider `ai-connector.user_provider`.
- A live connection from claude.ai or ChatGPT needs a public HTTPS host; the tests cover the OAuth flow and the MCP calls in process. `ai-connector.redirect_domains` holds the callback hosts of the two assistants as known when the layer was written; check them against the provider's current documentation when connecting.
