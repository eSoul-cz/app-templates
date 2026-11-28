### AI connector: Lunar panel

`laravel/ai-connector-lunar` plugs Lunar's own Filament panel (staff guard) into the AI connector (see "AI connector", "Plugging in a panel"):

- The tokens belong to **Lunar staff**, not to the shop's `User` (the customer account): `config ai-connector.user_provider` and `guard` are `staff`, the consent screen's login is the Lunar panel login (`filament.lunar.auth.login`). `App\Infrastructure\Models\Staff` extends Lunar's `Staff` with Passport's `HasApiTokens` and `OAuthenticatable` and takes its place in the provider `staff` (`config auth.providers.staff.model`), which is the supported extension point; Lunar's own staff resource keeps working on it.
- Gates (`App\Domain\Providers\AiConnectorLunarServiceProvider`): `use-ai-connector` = staff who may open the panel and are an admin or have at least one permission; `manage-ai-connections` = a Lunar admin (the `admin` flag). A project that maps roles differently redefines them with `Gate::define()`.
- Page **Připojení asistenti** (`App\Infrastructure\Filament\Pages\ConnectedAssistants`, `/admin/connected-assistants`): list and revoke, same rules as the Filament page. It is added to the panel in the provider's `boot()` (`LunarPanel::panel()` keeps only one closure, which `LunarPanelProvider` owns).
- `tests/Feature/AiConnector/PanelUsers.php` is this layer's: the core tests create and sign in Lunar staff through it.
