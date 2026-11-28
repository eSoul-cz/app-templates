
## Sign-in and AI connector (Claude and ChatGPT)

The layer `lsr/ai-connector` adds a minimal **sign-in** (a prerequisite: the connector acts as a signed-in user) and an **AI connector**: a client connects their own Claude or ChatGPT as a *custom connector*, a remote MCP server (Streamable HTTP) at `https://<domain>/mcp`. The assistant acts **as the person who approved it**, with the same rights and nothing more. It follows ADR-0004 and ships one tool (`whoami`) plus the base for the domain tools of a project.

### Sign-in

- `GET /login` (Inertia page `Login.vue`), `POST /login`, `POST /logout`. Passwords are Argon2id hashes in the table `users`; a login session is a random token in the HttpOnly, `SameSite=Lax` cookie `app_session` (`Secure` over HTTPS) and only its SHA-256 is stored in `login_sessions` (14 days, a new token at every sign-in, deleted on sign-out). Failed attempts are throttled in `login_attempts`: 5 per pair of e-mail and client address and 20 per client address in 15 minutes, so a stranger cannot lock the owner out of their account from another address. The client address is `REMOTE_ADDR`; behind a proxy or load balancer configure the web server's trusted proxies so that it is the real client address (otherwise everyone shares one address, and the same address also keys the limit on `POST /oauth/register`). Guessing one account from many addresses is not throttled; the Argon2id cost and the 12 character minimum limit it. The sign-in redirect (`next`) accepts only in-site paths.
- Create the first user with `php bin/console app:user:create <email> <name>` (the password is asked for without echo, 12 characters at least). There is no registration, no password reset and no roles: add them when the project needs them.
- Protect a route of your own with the `RequireLogin` middleware (`->middleware($this->serviceRef(RequireLogin::class))`); the person is then the request attribute `user` (`App\Services\Auth\User`).
- The login session lives in the database, not in the file session of `lsr/core`, so every RoadRunner worker and instance sees it.

### Switching the connector on

- `AI_CONNECTOR_ENABLED=true` (**off by default**). Off: `/mcp`, `/oauth/*`, `/.well-known/oauth-*` and `/settings/assistants` answer 404. Sign-in is not behind the switch.
- `APP_URL` is the public HTTPS origin (the OAuth issuer and the MCP resource). Claude and ChatGPT call the connector from their servers, so `localhost` cannot be connected.
- **Key material is a deploy secret**, never committed: `php bin/console ai-connector:generate-keys` prints `AI_CONNECTOR_PRIVATE_KEY`, `AI_CONNECTOR_PUBLIC_KEY` (RSA PEM, `\n` for line breaks) and `AI_CONNECTOR_ENCRYPTION_KEY`; keep them in 1Password (`app-secrets-in-1password`) and pass them to the container. Without them the token endpoint and `/mcp` answer 503. Rotating them signs every assistant out.
- `php bin/console app:install` creates the tables (`users`, `login_sessions`, `login_attempts`, `oauth_*`, `ai_tool_calls`, `ai_rate_limits`).
- `AI_CONNECTOR_REDIRECT_DOMAINS` lists where dynamic client registration may send the person back (default: Claude and ChatGPT; a domain and its subdomains, HTTPS only); never `*`. `AI_CONNECTOR_RATE_LIMIT` is requests per minute per access token (60).

### What it serves

| Route | Purpose |
|---|---|
| `GET /.well-known/oauth-protected-resource` (also `/mcp` suffix) | RFC 9728 metadata |
| `GET /.well-known/oauth-authorization-server` | RFC 8414 metadata (PKCE `S256`, public clients) |
| `POST /oauth/register` | dynamic client registration (RFC 7591), public clients, redirect URIs on the allowlist; 10 per minute per client address (429), clients without a token older than a day are deleted on the next registration |
| `GET/POST /oauth/authorize` | consent screen (Czech or English by `Accept-Language`), requires sign-in, PKCE `S256` required; never framed (`X-Frame-Options: DENY`) |
| `POST /oauth/token` | authorization code and refresh token grants (`league/oauth2-server`, 1 hour access tokens, 30 days refresh tokens, refresh tokens rotate and are single-use; presenting a spent one revokes every token of that person and client) |
| `GET/POST/DELETE /mcp` | the MCP server (`mcp/sdk`, stateless: no MCP session store, so any worker answers); 401 with `WWW-Authenticate: Bearer resource_metadata="..."` |
| `GET /settings/assistants` | "Connected assistants": list and revoke your own connections (revoking kills access and refresh tokens) |

Scopes are `content:read` and `content:write`. The consent screen lists what each means.

### Writing a tool

Add a class to `src/Mcp/Tools` (it is registered as a service automatically), extend `App\Mcp\ConnectorTool`, declare `name()`, `description()` and `requiredScope()`, optionally `authorize(User $user)` (throw `ToolDenied`) and provide `__invoke(RequestContext $context, <typed arguments>)` that returns `$this->run($context, $arguments, fn (User $user): mixed => ...)`. `run()` takes the person from the token, refuses a missing scope, calls the hook, runs the action and writes the audit record (arguments redacted: sensitive keys replaced, long strings cut). A tool calls application services and applies the same authorization as the web UI for the same action; it never changes code, configuration, users or permissions, deletes permanently or runs a raw query (ADR-0004, point 3). `docs/client/ai-connector.md` is the Czech client guide template (placeholders `{{...}}`); fill it in.
