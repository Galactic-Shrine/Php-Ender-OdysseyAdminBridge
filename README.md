# ender/odyssey-admin-bridge (alpha.9)

**Opt-in only**. WebAppFactory does not mount this module. Enable only after installing and configuring trusted session and authentication middlewares.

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
    new AuthorizationChecker($Roles), new CsrfTokenManager()
))->Register();
```

Call `Register()` **only once** after wiring `SessionMiddleware` (HTTPS `Secure` cookie) and `AuthenticationMiddleware` and the server-side principal. GET `/_odyssey` generates a one-time, session-bound CSRF token and renders the administrative forms; POST `/_odyssey/plugins` consumes it and applies only `enable`, `disable`, `configure`. The bridge verifies `odyssey.plugins.manage` on every request. Replays fail with 403 and outdated revisions fail with 409. No remote code installation, update execution or file uploads are implemented.

**Production hardening still required:** trusted user/role provider, TLS, audit trail, backups, distributed state storage on multi-host setups, rate limiting, origin policy and independent security review.
