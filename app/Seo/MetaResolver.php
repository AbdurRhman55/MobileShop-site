<?php

declare(strict_types=1);

namespace App\Seo;

use App\Core\Database;

/**
 * Resolves the complete meta-tag set for any public page.
 *
 * Priority: admin override (seo_meta row) → auto-generated default from
 * entity content → global fallback. Every page receives a unique title and
 * description; the audit report surfaces anything missing or duplicated.
 *
 * The resulting array feeds the shared <head> partial and the JSON-LD layer.
 */
final class MetaResolver
{
    /** Maximum practical title/description lengths (Google truncates beyond these). */
    public const TITLE_MAX       = 60;       // ~60 chars / 580px
    public const DESCRIPTION_MAX = 160;      // ~160 chars

    /**
     * @return array{
     *   title:string, description:string, canonical:string, robots:string,
     *   og:array{title:string,description:string,image:string,url:string,type:string,site_name:string,locale:string},
     *   twitter:array{card:string,title:string,description:string,image:string},
     *   custom_head:string, prev:?string, next:?string
     * }
     */
    public static function resolve(
        string $entityType,
        int $entityId,
        string $autoTitle,
        string $autoDescription,
        string $canonicalPath,
        array $overrides = [],
    ): array {
        $row = self::seoRow($entityType, $entityId);

        $siteName = (string) SeoSettings::get('site_name', 'Lala Mobiles');

        /* ------------------------------------------------------- title -- */
        $title = trim((string) ($row['seo_title'] ?? ''));
        if ($title === '') {
            $title = trim($autoTitle);
        }
        if ($title === '') {
            $title = (string) SeoSettings::get('default_seo_title', $siteName);
        }

        /* ------------------------------------------------ description -- */
        $description = trim((string) ($row['meta_description'] ?? ''));
        if ($description === '') {
            $description = trim($autoDescription);
        }
        if ($description === '') {
            $description = (string) SeoSettings::get('default_seo_description', '');
        }

        // Keep rendered meta within search-engine display limits. Stored rows
        // are authored to fit, but auto-generated fallbacks can run long.
        $title       = self::clamp($title, self::TITLE_MAX);
        $description = self::clamp($description, self::DESCRIPTION_MAX);

        /* ---------------------------------------------------- canonical -- */
        $canonicalPathResolved = Url::canonicalPath($canonicalPath, $row['canonical_path'] ?? null);
        $canonical = Url::absolute($canonicalPathResolved);

        /* ------------------------------------------------------ robots -- */
        // A controller-supplied noindex (filtered/faceted URLs, empty listings,
        // private areas) is a hard rule and must never be overridden by a stored
        // row's default index,follow. Otherwise the stored row is the admin
        // override, falling back to the controller/default value.
        $rowRobots      = trim((string) ($row['robots'] ?? ''));
        $overrideRobots = trim((string) ($overrides['robots'] ?? ''));
        if ($overrideRobots !== '' && str_contains($overrideRobots, 'noindex')) {
            $robots = $overrideRobots;
        } elseif ($rowRobots !== '') {
            $robots = $rowRobots;
        } elseif ($overrideRobots !== '') {
            $robots = $overrideRobots;
        } else {
            $robots = 'index,follow';
        }
        // Staging / whole-site noindex guard always wins.
        if (!SeoSettings::siteIndexable()) {
            $robots = 'noindex,nofollow,noarchive';
        }

        /* ---------------------------------------------------- OpenGraph -- */
        $ogImage = trim((string) ($row['og_image'] ?? ''));
        if ($ogImage === '') {
            $ogImage = (string) ($overrides['og_image'] ?? SeoSettings::get('og_default_image', 'img/og-default.png'));
        }
        $ogImageUrl = $ogImage === ''
            ? Url::absolute('img/og-default.png')
            : (preg_match('#^https?://#i', $ogImage) ? $ogImage : Url::absolute($ogImage));
        [$ogWidth, $ogHeight] = self::imageDimensions($ogImageUrl);

        $og = [
            'title'        => trim((string) ($row['og_title'] ?? '')) ?: $title,
            'description'  => trim((string) ($row['og_description'] ?? '')) ?: $description,
            'image'        => $ogImageUrl,
            'image_width'  => $ogWidth,
            'image_height' => $ogHeight,
            'image_alt'    => $title,
            'url'          => $canonical,
            'type'         => trim((string) ($row['og_type'] ?? '')) ?: ($overrides['og_type'] ?? 'website'),
            'site_name'    => $siteName,
            'locale'       => 'en_PK',
        ];

        /* ------------------------------------------------------ Twitter -- */
        $twImage = trim((string) ($row['twitter_image'] ?? ''));
        if ($twImage === '') {
            $twImage = $ogImage;
        }
        $twitter = [
            'card'        => trim((string) ($row['twitter_card'] ?? '')) ?: (string) SeoSettings::get('twitter_default_card', 'summary_large_image'),
            'title'       => trim((string) ($row['twitter_title'] ?? '')) ?: $og['title'],
            'description' => trim((string) ($row['twitter_description'] ?? '')) ?: $og['description'],
            'image'       => preg_match('#^https?://#i', $twImage) ? $twImage : Url::absolute($twImage),
        ];

        return [
            'title'       => $title,
            'description' => $description,
            'canonical'   => $canonical,
            'robots'      => $robots,
            'og'          => $og,
            'twitter'     => $twitter,
            'custom_head' => self::sanitizedCustomHead((string) ($row['custom_head'] ?? '')),
            'prev'        => $overrides['prev'] ?? null,
            'next'        => $overrides['next'] ?? null,
        ];
    }

    /** Fetch the seo_meta row for an entity (or null). */
    public static function seoRow(string $entityType, int $entityId): ?array
    {
        return Database::fetch(
            'SELECT * FROM seo_meta WHERE entity_type = ? AND entity_id = ?',
            [$entityType, $entityId]
        );
    }

    /**
     * Sanitize admin-supplied "custom head" HTML.
     *
     * Only <meta>, <link> and <title> elements are allowed — script, style,
     * iframe and event handlers are stripped to prevent stored XSS.
     */
    public static function sanitizedCustomHead(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        $allowed = ['meta', 'link', 'title'];
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        // Wrap so multiple root-level tags parse correctly.
        $doc->loadHTML(
            '<?xml encoding="utf-8"?><div id="__root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();

        $root = $doc->getElementById('__root');
        if (!$root instanceof \DOMElement) {
            return '';
        }

        $out = [];
        foreach (iterator_to_array($root->childNodes) as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (!in_array($tag, $allowed, true)) {
                continue; // drop scripts, styles, iframes, divs …
            }
            // Strip on* handlers and javascript: URLs from attributes.
            foreach (iterator_to_array($child->attributes) as $attr) {
                $name  = strtolower($attr->nodeName);
                $value = trim($attr->nodeValue ?? '');
                if (str_starts_with($name, 'on')) {
                    $child->removeAttribute($attr->nodeName);
                    continue;
                }
                if (preg_match('#^\s*javascript:#i', $value)) {
                    $child->removeAttribute($attr->nodeName);
                }
            }
            $out[] = $doc->saveHTML($child);
        }
        return implode("\n", $out);
    }

    /* ------------------------------------------------------- helpers -- */

    /** Trim a meta string to a hard character limit at a word boundary. */
    private static function clamp(string $text, int $max): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $limit = max(1, $max - 1); // reserve space for the ellipsis
        $cut   = mb_substr($text, 0, $limit + 1);
        $space = mb_strrpos($cut, ' ');
        $base  = $space !== false && $space > 0
            ? mb_substr($cut, 0, $space)
            : mb_substr($text, 0, $limit);
        $base = rtrim($base, " \t\n\r\0\x0B,.;:-\x{2014}\x{2013}");
        return $base . '…';
    }

    /**
     * Inspect the local file behind an OG image URL so og:image:width/height
     * reflect the real asset (1200x630 default, 1200x1200 product photos).
     *
     * @return array{0:int,1:int}
     */
    private static function imageDimensions(string $url): array
    {
        $rel      = $url;
        $origin   = rtrim(Url::origin(), '/');
        $fallback = [1200, 630];

        if (stripos($rel, $origin . '/') === 0) {
            $rel = substr($rel, strlen($origin) + 1);
        } elseif (preg_match('#^https?://#i', $rel)) {
            return str_contains($rel, '/img/products/') ? [1200, 1200] : $fallback;
        }
        $rel = ltrim($rel, '/');
        if (str_starts_with($rel, 'img/products/')) {
            $fallback = [1200, 1200];
        }
        $file = function_exists('public_path') ? public_path($rel) : (BASE_PATH . '/public/' . $rel);
        if (is_file($file)) {
            $size = @getimagesize($file);
            if (is_array($size) && !empty($size[0]) && !empty($size[1])) {
                return [(int) $size[0], (int) $size[1]];
            }
        }
        return $fallback;
    }

    /* -------------------------------------------------- length checks -- */

    public static function titleTooLong(string $t): bool
    {
        return mb_strlen($t) > self::TITLE_MAX + 15; // soft overage before flagging
    }

    public static function descriptionTooLong(string $d): bool
    {
        return mb_strlen($d) > self::DESCRIPTION_MAX + 20;
    }
}
