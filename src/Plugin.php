<?php

namespace Hitsteps\KirbyAnalytics;

use Closure;
use Kirby\Cms\App as Kirby;
use Kirby\Cms\Page;
use Throwable;

/**
 * Hitsteps Analytics plugin helpers (settings, request decision, logging).
 *
 * Since 1.0.2 the configured code is bound to this Kirby site: the loader is
 * only injected when the request host is one of the resolved site's own hosts
 * (its URL, the site root URL, every language URL) or an alias declared in the
 * `hitsteps.analytics.hosts` option. Explicit malformed option values (a code
 * option that is not a string, an `enabled` value that is neither true nor
 * false) are refused and logged instead of silently falling back to the
 * environment or switching tracking on.
 */
final class Plugin
{
    public const VERSION = '1.0.3';

    /** Signup link from the README, with the one platform source marker. */
    public const SIGNUP_URL = 'https://www.hitsteps.com/register.php?utm_source=kirby&utm_medium=plugin&utm_campaign=kirby_plugin';

    public const ENV_NAME = 'HITSTEPS_SITE_CODE';

    public const CODE_OPTION = 'hitsteps.analytics.code';
    public const ENABLED_OPTION = 'hitsteps.analytics.enabled';
    public const HOSTS_OPTION = 'hitsteps.analytics.hosts';

    /** One log line per reason per request lifetime, only for configuration problems. */
    private const LOG_MESSAGES = [
        'invalid_code' => 'the configured tracking code is not a Hitsteps site code; no tracking code was added',
        'malformed_code_option' => 'hitsteps.analytics.code is set to something that is not a string; set the 32-character site code or leave the option out and use the HITSTEPS_SITE_CODE environment variable; no tracking code was added',
        'malformed_env_code' => 'the HITSTEPS_SITE_CODE environment variable is not set to a string; no tracking code was added',
        'malformed_enabled_option' => 'hitsteps.analytics.enabled is neither true nor false; switch tracking off with exactly false (or 0, "0", "false", "off", "no") and back on with true; no tracking code was added',
        'host_not_bound' => 'this request host is not one of the hosts this site code is bound to; add it to hitsteps.analytics.hosts only if it is a real alias of this site; no tracking code was added',
        'no_request_host' => 'no request host could be read; no tracking code was added',
    ];

    /**
     * The configured code and a configuration reason.
     *
     * The `hitsteps.analytics.code` option wins and may be a Closure that is
     * resolved once. When the option resolves to a non-string (array, object,
     * resource), that is explicit malformed configuration and the environment is
     * never consulted instead: on another server the environment variable can
     * hold another site's code and silently select the wrong analytics
     * destination and its privacy settings. An empty string stays "not
     * configured" and keeps the documented HITSTEPS_SITE_CODE fallback.
     *
     * @return array{0: string, 1: string|null} the raw code and a reason to
     *         refuse rendering, or null when the code is usable.
     */
    public static function configuredCode(Kirby $kirby): array
    {
        $option = $kirby->option(self::CODE_OPTION, null);
        $configured = $option !== null;
        if ($configured) {
            if ($option instanceof Closure) {
                try {
                    $option = $option($kirby);
                } catch (Throwable) {
                    return ['', 'malformed_code_option'];
                }
            }
            if (!is_string($option)) {
                return ['', 'malformed_code_option'];
            }
            $code = trim($option);
            if ($code !== '') {
                return [$code, null];
            }
        }
        $env = getenv(self::ENV_NAME);
        if ($env === false || $env === '') {
            $env = $_ENV[self::ENV_NAME] ?? $_SERVER[self::ENV_NAME] ?? '';
        }
        if (!is_string($env)) {
            return ['', 'malformed_env_code'];
        }
        return [trim($env), null];
    }

    /**
     * The resolved loader switch. Any value that is neither true- nor
     * false-looking (a number, an array, an unknown string) is treated as
     * switched off and logged, so a config typo can never silently switch
     * tracking back on with a possibly wrong code.
     *
     * @return array{0: bool, 1: string|null} enabled and a reason to refuse
     *         when the value itself is malformed.
     */
    public static function enabled(Kirby $kirby): array
    {
        $value = $kirby->option(self::ENABLED_OPTION, true);
        if ($value instanceof Closure) {
            try {
                $value = $value($kirby);
            } catch (Throwable) {
                return [false, 'malformed_enabled_option'];
            }
        }
        if (self::isFalseValue($value)) {
            return [false, null];
        }
        if (self::isTrueValue($value)) {
            return [true, null];
        }
        return [false, 'malformed_enabled_option'];
    }

    /** True when the value is one of the documented false spellings. */
    private static function isFalseValue(mixed $value): bool
    {
        if ($value === false || $value === 0 || $value === 0.0) {
            return true;
        }
        if (!is_string($value)) {
            return false;
        }
        return in_array(strtolower(trim($value)), ['0', 'false', 'off', 'no', ''], true);
    }

    /** True when the value is one of the documented true spellings. */
    private static function isTrueValue(mixed $value): bool
    {
        if ($value === true || $value === 1 || $value === 1.0) {
            return true;
        }
        if (!is_string($value)) {
            return false;
        }
        return in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * True while Kirby 5+ renders the unsaved "changes" version (the Panel preview). Kirby sets the
     * version only for a valid preview token or a signed-in editor, so a visitor's query string cannot
     * switch tracking off. Kirby 4 has no content versions; its draft previews are drafts.
     */
    private static function rendersChanges(): bool
    {
        $class = 'Kirby\\Content\\VersionId';
        if (!class_exists($class) || !property_exists($class, 'render')) {
            return false;
        }
        $version = $class::$render;
        return $version !== null && $version->value() !== 'latest';
    }

    /**
     * Why this render must not get the loader, or null when it should. The Kirby facts are mapped onto the
     * shared Loader::skipReason() context; the error page, missing code, a request host that is not one of
     * the bound hosts and a malformed option are Kirby-side reasons.
     */
    public static function skipReason(Kirby $kirby, Page $page, string $contentType, string $code): ?string
    {
        if ($page->isErrorPage()) {
            return 'error_page';
        }
        if ($code === '') {
            return 'missing_code';
        }
        [$enabled, $enabledReason] = self::enabled($kirby);
        if ($enabledReason !== null) {
            return $enabledReason;
        }
        $hostReason = self::hostBindingReason($kirby);
        if ($hostReason !== null) {
            return $hostReason;
        }

        return Loader::skipReason([
            'console' => false,
            'cp' => false,
            'site' => true,
            'action' => false,
            'preview' => $page->isDraft() || self::rendersChanges(),
            'templateMode' => 'site',
            // Kirby page templates are HTML; a content representation (feed.json, sitemap.xml) is not.
            'template' => $contentType === 'html' ? $page->intendedTemplate()->name() : 'representation.' . $contentType,
            'contentType' => $kirby->response()->type(),
            'enabled' => $enabled,
            'code' => $code,
            'siteSelected' => true,
        ]);
    }

    /**
     * The site-to-key binding at render time: the request host must be one of the
     * hosts the configured code is bound to on this install. A Kirby site that is
     * reached on an unrelated host (a parked domain, a staging clone seeded with
     * the production environment variables) must not load another site's tracker.
     */
    public static function hostBindingReason(Kirby $kirby): ?string
    {
        $requestHost = self::requestHost($kirby);
        if ($requestHost === '') {
            return 'no_request_host';
        }
        if (!Loader::hostMatches($requestHost, self::boundHosts($kirby))) {
            return 'host_not_bound';
        }
        return null;
    }

    /**
     * The hosts the configured code may load on: the resolved site URL, the site
     * root URL, every language URL and the explicitly declared aliases.
     *
     * @return list<string>
     */
    public static function boundHosts(Kirby $kirby): array
    {
        $hosts = [];
        foreach ([$kirby->url(), $kirby->site()->url()] as $url) {
            $host = Loader::normalizeHost(is_scalar($url) ? $url : (string)$url);
            if ($host !== '') {
                $hosts[$host] = true;
            }
        }
        if (method_exists($kirby, 'languages')) {
            $languages = $kirby->languages();
            if ($languages !== null) {
                foreach ($languages as $language) {
                    if (method_exists($language, 'url')) {
                        $host = Loader::normalizeHost((string)$language->url());
                        if ($host !== '') {
                            $hosts[$host] = true;
                        }
                    }
                }
            }
        }
        foreach (self::hostList($kirby->option(self::HOSTS_OPTION, [])) as $host) {
            $hosts[$host] = true;
        }
        return array_keys($hosts);
    }

    /** @return list<string> normalizes any spelling of the hosts option. */
    private static function hostList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,;]+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        if (!is_array($value)) {
            return [];
        }
        $hosts = [];
        foreach ($value as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            $host = Loader::normalizeHost($entry);
            if ($host !== '') {
                $hosts[$host] = true;
            }
        }
        return array_keys($hosts);
    }

    /** The current request host; empty in a console/cli context. */
    private static function requestHost(Kirby $kirby): string
    {
        // HTTP_HOST is the host the visitor actually used (Katja: the "resolved site" for the
        // binding decision). Kirby's own Request url is server-name based and can stay the
        // fallback; in reverse-proxy and php -S setups SERVER_NAME alone would always match
        // the bind address and never reveal a foreign Host.
        foreach ([$_SERVER['HTTP_HOST'] ?? '', $_SERVER['SERVER_NAME'] ?? ''] as $value) {
            $host = Loader::normalizeHost((string)$value);
            if ($host !== '') {
                return $host;
            }
        }
        $request = method_exists($kirby, 'request') ? $kirby->request() : null;
        if ($request !== null && method_exists($request, 'url')) {
            return Loader::normalizeHost((string)$request->url());
        }
        return '';
    }

    /** Decide for this render and add the loader when every condition holds. Never breaks a page. */
    public static function render(string $contentType, string $html, Page $page): string
    {
        try {
            $kirby = $page->kirby();
            [$code, $configReason] = self::configuredCode($kirby);
            $reason = $configReason;
            if ($reason === null) {
                $reason = self::skipReason($kirby, $page, $contentType, $code);
            }
            if ($reason === null) {
                [$html, $reason] = Loader::inject($html, $code);
            }
            $message = self::LOG_MESSAGES[$reason] ?? null;
            if ($message !== null) {
                self::log($message);
            }
        } catch (Throwable $e) {
            self::log('tracking code skipped: ' . $e->getMessage());
        }
        return $html;
    }

    /** One line per request in the PHP error log, only for configuration problems. */
    private static function log(string $message): void
    {
        static $logged = [];
        if (isset($logged[$message])) {
            return;
        }
        $logged[$message] = true;
        error_log('Hitsteps Analytics: ' . $message);
    }
}
