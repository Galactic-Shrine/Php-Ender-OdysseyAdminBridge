# Odyssey TE Admin routes in Ender

## Registering the dashboard

The existing alpha.10 bridge exposes explicit routes. Use the matching development sources to add maintenance support. The host application supplies the router, the trusted role provider, the project root and an Odyssey environment with its installed plugins registered. The private `var/` directory must exist and be writable. Keep the same store and state key for the visitor integration.

**Opt-in only**. WebAppFactory does not mount this module. Enable only after installing and configuring trusted session and authentication middleware. Supply a per-request locale and a translation closure accepting a key and default text.

```php
use GalacticShrine\Ender\Csrf\CsrfTokenManager;
use GalacticShrine\Ender\OdysseyAdminBridge\OdysseyAdminRoutes;
use GalacticShrine\Ender\Security\Authorization\AuthorizationChecker;
use GalacticShrine\Odyssey\Admin\PluginAdministration;
use GalacticShrine\Odyssey\Admin\Storage\JsonPluginStateStore;

$Roles->SetRole('site-maintainer', ['odyssey.plugins.manage']); // dynamic server-side permissions
$Management = new PluginAdministration(
    $Environment->Plugins(), new JsonPluginStateStore($ProjectRoot . '/var/odyssey-plugins.json')
);
(new OdysseyAdminRoutes(
    $Router, $Management, $Environment->Plugins(),
    new AuthorizationChecker($Roles), new CsrfTokenManager(),
    Translator: $Translate, Locale: $Locale
))->Register();
```

## Request contract

Call `Register()` once after wiring `SessionMiddleware` with a secure HTTPS cookie and `AuthenticationMiddleware` with a server-side principal. Every request requires `odyssey.plugins.manage` and a session.

- `GET /_odyssey` reads the saved state and returns an uncached dashboard with a one-time CSRF token bound to the session. A custom `Prefix` replaces `/_odyssey` on both routes.
- `POST /_odyssey/plugins` accepts `application/x-www-form-urlencoded` up to 16,384 bytes. Send `plugin`, `operation`, `revision` from the form and `_csrf_token`. Availability operations are `enable`, `disable` and `maintenance`. Only `configure` accepts an additional `settings` array.
- The selected availability determines the public reason. The bridge rejects extra fields such as `reason` and `message`. A submitted reason cannot introduce arbitrary markup or expose diagnostics.

| HTTP status | Result |
| --- | --- |
| 200 | The authorized dashboard is ready. |
| 303 | The POST succeeded. Follow the redirect to reload the state and token. |
| 400 | A required field or the submitted revision is malformed. |
| 401 | The principal is missing. |
| 403 | Permission, session or CSRF verification failed, including token replay. |
| 409 | Another writer changed the state. Reload and review before resubmitting. |
| 415 | The body is too large or the media type is unsupported. |
| 422 | The operation, fields, typed settings or dependency transition are invalid. |

Reload the dashboard after a rejected edit. Never replace a stale form revision with the latest value automatically. A repeated saved choice keeps its revision.

## Visitor integration

Use the same private state store and registered manager for the environment and administration within each request. For visitors call `$Management->Refresh()` after registering trusted plugins and before rendering. Keep the dashboard routes opt-in. To translate the public notices, pass `PluginMessage: PluginAdministration::PublicMessages($Translate)` when constructing Odyssey and `Translator: $Translate, Locale: $Locale` to the routes. The host closure receives a key and a plain-text fallback. The keys are `odyssey.plugin.disabled`, `odyssey.plugin.maintenance` and `odyssey.plugin.removed`. The UI previews the first two reasons. Do not pass diagnostics or private data through translations.

Use a compatible Odyssey engine and Admin for maintenance. Each stored choice survives a reload. Old `enabled` and `settings` records need no rewrite. Maintenance adds a boolean flag while disabled. Administrators cannot lift a host lock, install, update or remove code. For a retired plugin, declare only the former filter names in the host's trusted catalogue before refresh, for example `$Plugins->DeclareRemoved('badge', ['add_badge']);`. Such declarations do not appear in the management form.

## Host responsibilities

Before production use, configure a trusted user and role provider, TLS, an audit trail, backups, rate limiting and an origin policy. Use shared storage with atomic revision checks on multiple hosts. Arrange an independent security review.

Alpha.10 optionally accepts `Releases: [new PluginManifest('seo', '1.1.0')]` (import `GalacticShrine\Odyssey\Plugin\PluginManifest`). The authorized dashboard shows compatibility information only. Supply trusted metadata from application configuration, never from request input. Omit the argument to preserve the existing page. To opt into SQLite persistence, replace the JSON store with `GalacticShrine\Odyssey\Admin\Storage\SqlitePluginStateStore` after migrating existing state. All route protections are unchanged.
