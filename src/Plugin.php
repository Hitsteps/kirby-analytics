<?php

namespace Hitsteps\KirbyAnalytics;

use Closure;
use Kirby\Cms\App as Kirby;
use Kirby\Cms\Page;
use Throwable;

/**
 * Hitsteps Analytics plugin helpers (settings, request decision, logging).
 */
final class Plugin
{
    public const VERSION = '1.0.0';

    /** Signup link from the README, with the one platform source marker. */
    public const SIGNUP_URL = 'https://www.hitsteps.com/register.php?utm_source=kirby&utm_medium=plugin&utm_campaign=kirby_plugin';

    public const ENV_NAME = 'HITSTEPS_SITE_CODE';

    /** The configured code: the `hitsteps.analytics.code` option, else the HITSTEPS_SITE_CODE environment variable. */
    public static function configuredCode(Kirby $kirby): string
    {
        $code = $kirby->option('hitsteps.analytics.code');
        if ($code instanceof Closure) {
            $code = $code($kirby);
        }
        if (!is_scalar($code) || trim((string)$code) === '') {
            $code = getenv(self::ENV_NAME);
            if ($code === false || $code === '') {
                $code = $_ENV[self::ENV_NAME] ?? $_SERVER[self::ENV_NAME] ?? '';
            }
        }
        return is_scalar($code) ? trim((string)$code) : '';
    }

    /**
     * Why this render must not get the loader, or null when it should. The Kirby facts are mapped onto the
     * shared Loader::skipReason() context; the error page and missing code are Kirby-side reasons.
     */
    public static function skipReason(Kirby $kirby, Page $page, string $contentType, string $code): ?string
    {
        if ($page->isErrorPage()) {
            return 'error_page';
        }
        if ($code === '') {
            return 'missing_code';
        }
        $enabled = $kirby->option('hitsteps.analytics.enabled', true);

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
            'enabled' => $enabled !== false && $enabled !== 0 && $enabled !== '0' && $enabled !== 'false',
            'code' => $code,
            'siteSelected' => true,
        ]);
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

    /** Decide for this render and add the loader when every condition holds. Never breaks a page. */
    public static function render(string $contentType, string $html, Page $page): string
    {
        try {
            $kirby = $page->kirby();
            $code = self::configuredCode($kirby);
            $reason = self::skipReason($kirby, $page, $contentType, $code);
            if ($reason === null) {
                [$html, $reason] = Loader::inject($html, $code);
            }
            if ($reason === 'invalid_code') {
                self::log('the configured tracking code is not a Hitsteps site code; no tracking code was added');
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
