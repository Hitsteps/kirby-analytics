<?php

/**
 * Hitsteps Analytics for Kirby.
 *
 * Adds the standard Hitsteps loader (one async <script> before </head>) to the
 * front-end HTML pages Kirby renders. Nothing is added to the Panel, the API,
 * JSON/XML/RSS representations, the error (404) page, drafts and previews,
 * pages that already carry a Hitsteps loader, when the plugin is switched off,
 * when the code is missing, invalid or malformed, or when the request host is
 * not one of the hosts the code is bound to (the resolved site URL, every
 * language URL and the hitsteps.analytics.hosts aliases). Consent, masking and
 * privacy behavior stay with the Hitsteps site settings the loader reads.
 *
 * The tracking-code contract and the page rewrite are the same Loader class as
 * the Hitsteps Craft CMS plugin (src/Loader.php).
 */

use Hitsteps\KirbyAnalytics\Plugin;
use Kirby\Cms\App as Kirby;
use Kirby\Cms\Page;

// ZIP installs have no Composer autoloader for this package.
if (!class_exists(Plugin::class)) {
    require_once __DIR__ . '/src/Loader.php';
    require_once __DIR__ . '/src/Plugin.php';
}

Kirby::plugin(
    'hitsteps/analytics',
    [
        'options' => [
            // 32-hex site code, the 37-character site code or the whole tracking snippet; empty = HITSTEPS_SITE_CODE env.
            'code' => null,
            'enabled' => true,
            // Extra hosts the code may load on, besides the resolved site and language URLs.
            // www and apex forms of the same domain match automatically.
            'hosts' => [],
        ],
        'hooks' => [
            'page.render:after' => function (string $contentType, array $data, string $html, Page $page) {
                return Plugin::render($contentType, $html, $page);
            },
        ],
    ],
    version: Plugin::VERSION
);
