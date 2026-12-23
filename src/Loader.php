<?php

namespace Hitsteps\KirbyAnalytics;

/**
 * Tracking-code parsing, the request decision and the page rewrite.
 *
 * Pure functions with no Craft dependency, so tests/run-unit.php can exercise
 * them with plain PHP. The code contract and the loader tag are the same as the
 * Hitsteps Plesk extension (integrations/plesk/ext/hitsteps/plib/library/Code.php).
 */
final class Loader
{
    public const SCRIPT_HOST = 'hitsteps.dev';

    /** The earlier tag host. Its tags keep working and still count as a Hitsteps loader. */
    private const LEGACY_SCRIPT_HOST = 'edgecdnplus.com';

    /** Template extensions Craft serves as HTML (no extension also means HTML). */
    private const HTML_EXTENSIONS = ['', 'html', 'htm', 'twig'];

    /**
     * Accept a pasted tracking code snippet or <script> tag, the 37-char site
     * code (md5 + 5-char suffix) or the 32-hex form. Returns the 32 lowercase
     * hex chars, or null.
     */
    public static function normalize(mixed $input): ?string
    {
        if (!is_scalar($input)) {
            return null;
        }
        $input = trim((string)$input);
        if ($input === '') {
            return null;
        }
        if (preg_match('/[?&](?:amp;)?code=([A-Za-z0-9]+)/', $input, $m)) {
            $input = $m[1];
        }
        if (!preg_match('/^([A-Fa-f0-9]{32})[A-Za-z0-9]{0,5}$/', $input, $m)) {
            return null;
        }
        return strtolower($m[1]);
    }

    /**
     * The value kept in settings: an environment variable reference ($NAME)
     * stays as typed, anything that parses becomes the 32-hex code, anything
     * else stays trimmed so validation can report it.
     */
    public static function storedValue(mixed $input): string
    {
        $input = is_scalar($input) ? trim((string)$input) : '';
        if ($input === '' || str_starts_with($input, '$')) {
            return $input;
        }
        return self::normalize($input) ?? $input;
    }

    /**
     * The bare lowercase host of a URL or host value: scheme, userinfo, port and
     * path are removed, the trailing dot is dropped and IDNs become punycode when
     * the intl extension is available. Used to bind a configured site code to the
     * hosts of the resolved site (HIT-21842).
     */
    public static function normalizeHost(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }
        if (strpos($value, '://') === false && !str_starts_with($value, '//')) {
            $value = 'http://' . $value;
        }
        $parts = parse_url($value);
        $host = is_array($parts) && isset($parts['host']) && is_string($parts['host']) ? trim($parts['host']) : '';
        if ($host === '') {
            return '';
        }
        $host = strtolower(rtrim($host, '.'));
        if ($host !== '' && function_exists('idn_to_ascii') && defined('INTL_IDNA_VARIANT_UTS46')) {
            $ascii = @idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (is_string($ascii) && $ascii !== '') {
                $host = strtolower($ascii);
            }
        }
        return $host;
    }

    /**
     * True when the request host is one of the bound hosts. The www. and apex
     * (bare) forms of the same registrable domain count as the same host, so a
     * redirect between them cannot switch the configured tracker off.
     */
    public static function hostMatches(mixed $requestHost, array $boundHosts): bool
    {
        $requestHost = self::normalizeHost($requestHost);
        if ($requestHost === '') {
            return false;
        }
        foreach ($boundHosts as $host) {
            $host = self::normalizeHost($host);
            if ($host === '') {
                continue;
            }
            if ($requestHost === $host || $requestHost === 'www.' . $host || $host === 'www.' . $requestHost) {
                return true;
            }
        }
        return false;
    }

    public static function scriptTag(string $code): string
    {
        return '<script data-cfasync="false" src="https://' . self::SCRIPT_HOST . '/code?code=' . $code . '" async></script>';
    }

    /**
     * A Hitsteps loader path: hitsteps.dev/code or edgecdnplus.com/code, or code.js (today's
     * tag, the earlier tag and the dashboard's advanced tracker), <sub>.hitsteps.com/code (white-label hosts), or a
     * legacy hitsteps.com/track.php, track.js.php or track.min.js.php. The
     * tracker-manifest.json or tracking-code pages and hitsteps.dev/codes.js are not.
     */
    private const LOADER_PATH = '(?:(?:(?:edgecdnplus|hitsteps)\.com|hitsteps\.dev)/code(?:\.js)?(?![\w.-])'
        . '|hitsteps\.com/track(?:\.min)?(?:\.js)?\.php(?![\w.-]))';

    /** A src/data-src value that loads Hitsteps: the URL itself starts with the loader host. */
    private const SRC_LOADER = '~^\s*(?:https?:)?//(?:[a-z0-9-]+\.)*' . self::LOADER_PATH . '~i';

    /**
     * A loader inside inline script code. No "//" is required right before the host:
     * the classic snippets build the URL as protocol + '//' + hstcs + 'edgecdnplus.com/code...'.
     */
    private const INLINE_LOADER = '~(?<![\w.-])(?:[a-z0-9-]+\.)*' . self::LOADER_PATH . '~i';

    /** The attributes of a start tag (quoted values may contain ">"). */
    private const TAG_ATTRS = '(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+';

    /**
     * The next token that matters: a comment start, the start tag of an element
     * whose content is text rather than tags (script, style, textarea, title, ...),
     * an <img> tag or </head>. Groups: 1 raw-text element name, 2 its attributes,
     * 3 img attributes.
     */
    private const TOKEN = '~<!--'
        . '|<(script|style|textarea|title|xmp|template|noembed|noframes)\b(' . self::TAG_ATTRS . ')>'
        . '|<img\b(' . self::TAG_ATTRS . ')>'
        . '|</head\s*>~i';

    /**
     * True when the page already carries a Hitsteps loader (manual paste, another
     * plugin): a <script> or <img> (also inside <noscript>) whose src points at a
     * loader URL, or an inline script that loads one (the dashboard snippet).
     * Page text that only quotes a Hitsteps URL does not count: visible text,
     * escaped <pre>/<code> samples, href links, comments and <textarea> content.
     */
    public static function hasLoader(string $html): bool
    {
        if (stripos($html, self::SCRIPT_HOST) === false && stripos($html, self::LEGACY_SCRIPT_HOST) === false
            && stripos($html, 'hitsteps.com') === false) {
            return false;
        }
        $tokens = self::scan($html);
        if ($tokens === null) {
            // PCRE gave up on a start tag: keep the old substring check, which can only skip a tag.
            $lower = strtolower($html);
            return str_contains($lower, self::SCRIPT_HOST . '/code') || str_contains($lower, self::LEGACY_SCRIPT_HOST . '/code')
                || str_contains($lower, 'hitsteps.com/track');
        }
        foreach ($tokens as $t) {
            if ($t['type'] === 'img' && self::srcIsLoader($t['attributes'])) {
                return true;
            }
            if ($t['type'] === 'raw' && $t['name'] === 'script') {
                if (self::srcIsLoader($t['attributes'])) {
                    return true;
                }
                $isJson = preg_match('~(?:^|\s)type\s*=\s*["\']?[^"\'\s>]*json~i', $t['attributes']) === 1;
                if (!$isJson && preg_match(self::INLINE_LOADER, str_replace('\/', '/', $t['content'])) === 1) {
                    return true;
                }
            }
        }
        return false;
    }

    /** True when a src (or consent-manager data-src) attribute holds a loader URL. */
    private static function srcIsLoader(string $attributes): bool
    {
        $pattern = '~(?:^|\s)(?:data-)?src\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i';
        if (!preg_match_all($pattern, $attributes, $all, PREG_SET_ORDER)) {
            return false;
        }
        foreach ($all as $a) {
            $url = html_entity_decode(($a[1] ?? '') . ($a[2] ?? '') . ($a[3] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match(self::SRC_LOADER, $url) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Left-to-right token pass, like the browser's: comments are skipped, and a
     * raw-text element runs to its own closing tag (so a "</head>" or "<img" in
     * an inline script is script text). Linear: the regex only finds start tags,
     * strpos finds the ends. With $untilHeadEnd it stops after the first </head>.
     * Returns null when PCRE gives up on a start tag.
     *
     * @return list<array{type: string, offset: int, name?: string, attributes?: string, content?: string}>|null
     */
    private static function scan(string $html, bool $untilHeadEnd = false): ?array
    {
        $tokens = [];
        $offset = 0;
        $length = strlen($html);
        while ($offset < $length) {
            $found = preg_match(self::TOKEN, $html, $m, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $offset);
            if ($found === false) {
                return null;
            }
            if ($found === 0) {
                break;
            }
            [$text, $at] = $m[0];
            $end = $at + strlen($text);
            if ($text === '<!--') {
                $close = strpos($html, '-->', $end);
                $offset = $close === false ? $length : $close + 3;
            } elseif ($m[1][0] !== null) {
                $name = strtolower($m[1][0]);
                [$contentEnd, $offset] = self::closingTag($html, $name, $end);
                $tokens[] = ['type' => 'raw', 'offset' => $at, 'name' => $name, 'attributes' => (string)$m[2][0],
                    'content' => substr($html, $end, $contentEnd - $end)];
            } elseif ($m[3][0] !== null) {
                $tokens[] = ['type' => 'img', 'offset' => $at, 'attributes' => $m[3][0]];
                $offset = $end;
            } else {
                $tokens[] = ['type' => 'head_end', 'offset' => $at];
                $offset = $end;
                if ($untilHeadEnd) {
                    break;
                }
            }
        }
        return $tokens;
    }

    /**
     * Where a raw-text element's content ends and scanning resumes: [start of
     * "</name", end of that closing tag]. Without a closing tag the content runs
     * to the end of the document, as in a browser.
     *
     * @return array{int, int}
     */
    private static function closingTag(string $html, string $name, int $from): array
    {
        $length = strlen($html);
        $needle = '</' . $name;
        while (($pos = stripos($html, $needle, $from)) !== false) {
            $after = $pos + strlen($needle);
            if ($after >= $length || strpbrk($html[$after], " \t\n\r\f/>") !== false) {
                $gt = strpos($html, '>', $after);
                return [$pos, $gt === false ? $length : $gt + 1];
            }
            $from = $after;
        }
        return [$length, $length];
    }

    /** Offset of the first </head> that is markup, not inside a comment, script or other raw-text element. */
    private static function headClosePos(string $html): ?int
    {
        $tokens = self::scan($html, true);
        if ($tokens === null) {
            $pos = stripos($html, '</head>');
            return $pos === false ? null : $pos;
        }
        foreach ($tokens as $t) {
            if ($t['type'] === 'head_end') {
                return $t['offset'];
            }
        }
        return null;
    }

    /**
     * True when a settings save would store "switched on, no site": the project
     * config drops an empty list and the '*' default (every site) comes back on
     * the next load, so such a save has to be refused.
     */
    public static function missingSiteList(bool $enabled, mixed $sites): bool
    {
        return $enabled && $sites !== '*' && (!is_array($sites) || $sites === []);
    }

    /**
     * Why this render must not get the loader, or null when it should.
     *
     * $context keys: console, cp, site, action, preview (bools), templateMode,
     * template, contentType (string|null), enabled (bool), code (normalized
     * code or null), siteSelected (bool).
     */
    public static function skipReason(array $context): ?string
    {
        if (!empty($context['console'])) {
            return 'console';
        }
        if (!empty($context['cp']) || empty($context['site'])) {
            return 'not_site_request';
        }
        if (!empty($context['action'])) {
            return 'action_request';
        }
        if (!empty($context['preview'])) {
            return 'preview';
        }
        if (($context['templateMode'] ?? '') !== 'site') {
            return 'not_site_template';
        }
        if (!self::templateIsHtml((string)($context['template'] ?? ''))) {
            return 'not_html_template';
        }
        if (!self::contentTypeIsHtml($context['contentType'] ?? null)) {
            return 'not_html_response';
        }
        if (empty($context['enabled'])) {
            return 'disabled';
        }
        if (!is_string($context['code'] ?? null) || self::normalize($context['code']) === null) {
            return 'invalid_code';
        }
        if (empty($context['siteSelected'])) {
            return 'site_not_selected';
        }
        return null;
    }

    public static function templateIsHtml(string $template): bool
    {
        $ext = strtolower(pathinfo($template, PATHINFO_EXTENSION));
        return in_array($ext, self::HTML_EXTENSIONS, true);
    }

    public static function contentTypeIsHtml(?string $contentType): bool
    {
        if ($contentType === null || trim($contentType) === '') {
            return true;
        }
        $type = strtolower(trim(explode(';', $contentType, 2)[0]));
        return $type === 'text/html' || $type === 'application/xhtml+xml';
    }

    /**
     * Put one loader before the first real </head> (one inside a comment or an
     * inline script does not count). Returns [html, null] when it was
     * added, or the unchanged html with the reason ('invalid_code', 'no_head',
     * 'already_present').
     */
    public static function inject(string $html, ?string $code): array
    {
        $code = self::normalize($code);
        if ($code === null) {
            return [$html, 'invalid_code'];
        }
        $pos = self::headClosePos($html);
        if ($pos === null) {
            return [$html, 'no_head'];
        }
        if (self::hasLoader($html)) {
            return [$html, 'already_present'];
        }
        return [substr($html, 0, $pos) . self::scriptTag($code) . substr($html, $pos), null];
    }

    /** True when the site is in the selection ('*' = every site). */
    public static function siteSelected(mixed $sites, ?string $siteHandle): bool
    {
        if ($sites === '*') {
            return true;
        }
        if (!is_array($sites) || $siteHandle === null) {
            return false;
        }
        return in_array($siteHandle, $sites, true);
    }
}
