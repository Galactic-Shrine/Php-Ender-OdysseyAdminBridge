<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\OdysseyAdminBridge;

use GalacticShrine\Ender\Csrf\CsrfTokenManager;
use GalacticShrine\Ender\HttpFoundation\Request;
use GalacticShrine\Ender\HttpFoundation\Response;
use GalacticShrine\Ender\Routing\Router;
use GalacticShrine\Ender\Security\Authorization\AuthorizationChecker;
use GalacticShrine\Ender\Security\Principal;
use GalacticShrine\Ender\Session\Session;
use GalacticShrine\Odyssey\Admin\EditablePluginDashboard;
use GalacticShrine\Odyssey\Admin\Exception\StateConflictException;
use GalacticShrine\Odyssey\Admin\PluginAdministration;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Plugin\PluginManager;

/**
 * Explicit opt-in HTTP routes. The host must place SessionMiddleware and
 * AuthenticationMiddleware before the router, and use TLS in production.
 * AuthZ is checked for every request; POST also requires a session CSRF token.
 */
final readonly class OdysseyAdminRoutes
{
    private const PERMISSION = 'odyssey.plugins.manage';
    private const CSRF_PURPOSE = 'odyssey.admin.plugins';

    /** Optional translation callback: fn(string $Key, string $Fallback): string.
     * @param list<\GalacticShrine\Odyssey\Plugin\PluginManifest>|null $Releases Trusted local release catalog. */
    public function __construct(
        private Router $Router,
        private PluginAdministration $Administration,
        private PluginManager $Plugins,
        private AuthorizationChecker $Authorization,
        private CsrfTokenManager $Csrf,
        private ?\Closure $Translator = null,
        private string $Prefix = '/_odyssey',
        private string $Locale = 'en',
        private ?array $Releases = null,
    ) {
        if (preg_match('#\A/(?!/)[a-zA-Z0-9/_-]{1,140}\z#', $Prefix) !== 1 || str_ends_with($Prefix, '/')) {
            throw new \InvalidArgumentException('Invalid Odyssey admin route prefix.');
        }
    }

    /** Routes are never registered automatically by the framework or Odyssey. */
    public function Register(): void
    {
        $this->Router->Add(['GET'], $this->Prefix,
            fn (Request $Request): Response => $this->Index($Request), 'odyssey.admin.index');
        $this->Router->Add(['POST'], $this->Prefix . '/plugins',
            fn (Request $Request): Response => $this->Change($Request), 'odyssey.admin.plugins.change');
    }

    private function Index(Request $Request): Response
    {
        if (($Denied = $this->Authorize($Request)) !== null) { return $Denied; }
        $Session = $Request->Attribute(Session::class);
        if (!$Session instanceof Session) { return $this->Error(403, 'odyssey.admin.session_required', 'Secure session required.'); }
        $Snapshot = $this->Administration->Refresh();
        $Token = $this->Csrf->Generate($Session, self::CSRF_PURPOSE);
        $Dashboard = new EditablePluginDashboard($this->Plugins, $this->Translator, $this->Locale, $this->Releases);
        return new Response($Dashboard->Render($this->Prefix . '/plugins', $Token, $Snapshot['revision']), 200,
            ['content-type' => 'text/html; charset=UTF-8', 'cache-control' => 'no-store',
             'x-frame-options' => 'DENY', 'x-content-type-options' => 'nosniff', 'referrer-policy' => 'no-referrer']);
    }

    /**
     * [EN] Checks authorization, the session token and the form fields before applying a versioned change.
     * [FR] Vérifie les droits, le jeton de session et les champs avant d’appliquer une modification versionnée.
     */
    private function Change(Request $Request): Response
    {
        if (($Denied = $this->Authorize($Request)) !== null) { return $Denied; }
        $Session = $Request->Attribute(Session::class);
        if (!$Session instanceof Session) { return $this->Error(403, 'odyssey.admin.session_required', 'Secure session required.'); }
        if (strlen($Request->Body) > 16384 || strtolower(trim(explode(';', $Request->Header('content-type', ''), 2)[0])) !== 'application/x-www-form-urlencoded') {
            return $this->Error(415, 'odyssey.admin.form_required', 'Expected a URL-encoded form.');
        }
        parse_str($Request->Body, $Fields);
        $Token = $Fields['_csrf_token'] ?? null;
        if (!is_string($Token) || !$this->Csrf->Consume($Session, self::CSRF_PURPOSE, $Token)) {
            return $this->Error(403, 'odyssey.admin.csrf_invalid', 'Invalid CSRF token.');
        }
        $Name = $Fields['plugin'] ?? null;
        $Operation = $Fields['operation'] ?? null;
        $Revision = $Fields['revision'] ?? null;
        if (!is_string($Name) || !is_string($Operation) || !is_string($Revision)
            || strlen($Revision) > 16 || !ctype_digit($Revision) || $Revision > (string)PHP_INT_MAX) {
            return $this->Error(400, 'odyssey.admin.invalid_request', 'Invalid management request.');
        }
        try {
            $Allowed = ['plugin', 'operation', 'revision', '_csrf_token'];
            if ($Operation === 'configure') { $Allowed[] = 'settings'; }
            if (!in_array($Operation, ['enable', 'disable', 'maintenance', 'configure'], true)
                || array_diff(array_keys($Fields), $Allowed) !== []) {
                throw new \InvalidArgumentException('Unsupported plugin form.');
            }
            $Settings = [];
            if ($Operation === 'configure') {
                $Values = $Fields['settings'] ?? [];
                if (!is_array($Values)) { throw new \InvalidArgumentException('Invalid settings.'); }
                $Settings = $this->ConvertSettings($Name, $Values);
            }
            $this->Administration->Apply($Name, $Operation, (int)$Revision, $Settings);
        } catch (StateConflictException) {
            return $this->Error(409, 'odyssey.admin.state_conflict', 'State changed. Refresh the page.');
        } catch (TemplateException|\InvalidArgumentException) {
            return $this->Error(422, 'odyssey.admin.invalid_operation', 'Invalid plugin operation or configuration.');
        }
        return new Response('', 303, ['location' => $this->Prefix, 'cache-control' => 'no-store']);
    }

    /**
     * [EN] Converts only submitted fields so omitted settings retain their stored values.
     * [FR] Convertit uniquement les champs transmis pour conserver la valeur des réglages omis.
     *
     * @param array<string,mixed> $Input
     * @return array<string,string|int|bool>
     */
    private function ConvertSettings(string $Name, array $Input): array
    {
        $Manifest = $this->Plugins->Manifest($Name);
        if (array_diff(array_keys($Input), array_keys($Manifest->SettingsSchema)) !== []) {
            throw new \InvalidArgumentException('Unknown plugin setting.');
        }
        $Values = [];
        foreach ($Input as $Key => $Value) {
            if (!is_string($Value)) { throw new \InvalidArgumentException('Setting must be a string form value.'); }
            $Type = $Manifest->SettingsSchema[$Key]['type'];
            $Values[$Key] = match ($Type) {
                'boolean' => match ($Value) {
                    'true' => true,
                    'false' => false,
                    default => throw new \InvalidArgumentException('Invalid boolean setting.'),
                },
                'integer' => $this->ParseInteger($Value),
                'string' => $Value,
                default => throw new \InvalidArgumentException('Invalid setting type.'),
            };
        }
        // Validate the merged settings in Apply(), without resetting omitted fields to defaults.
        return $Values;
    }

    private function ParseInteger(string $Value): int
    {
        if (preg_match('/\A-?(?:0|[1-9][0-9]*)\z/D', $Value) !== 1) {
            throw new \InvalidArgumentException('Invalid integer setting.');
        }
        $Parsed = filter_var($Value, FILTER_VALIDATE_INT);
        if ($Parsed === false) { throw new \InvalidArgumentException('Setting integer out of range.'); }
        return $Parsed;
    }

    private function Authorize(Request $Request): ?Response
    {
        $Principal = $Request->Attribute(Principal::class);
        if (!$Principal instanceof Principal) {
            return $this->Error(401, 'odyssey.admin.authentication_required', 'Authentication required.');
        }
        if (!$this->Authorization->IsGranted($Principal, self::PERMISSION)) {
            return $this->Error(403, 'odyssey.admin.access_denied', 'Access denied.');
        }
        return null;
    }

    private function Error(int $Status, string $Key, string $Fallback): Response
    {
        $Message = $this->Translator === null ? $Fallback : ($this->Translator)($Key, $Fallback);
        return new Response($Message, $Status,
            ['content-type' => 'text/plain; charset=UTF-8', 'cache-control' => 'no-store']);
    }
}
