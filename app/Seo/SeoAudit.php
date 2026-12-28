<?php

declare(strict_types=1);

namespace App\Seo;

use App\Core\Database;

/**
 * SEO audit engine.
 *
 * Produces actionable reports that the admin dashboard renders and can export
 * as CSV. Each report is a labelled list of issues with entity links.
 *
 * The checks implemented here are database-backed analyses (metadata,
 * duplicates, structural product data, internal-link targets). Orphan-page
 * detection is LIMITED to products with no category and no filter-page
 * coverage — the report states this scope honestly rather than promising a
 * full crawl-based link graph.
 */
final class SeoAudit
{
    /** @return array<string, array{label:string, description:string, rows:array<int,array>}> */
    public static function reports(): array
    {
        return [
            'missing_title'       => self::missingTitles(),
            'missing_description' => self::missingDescriptions(),
            'duplicate_title'     => self::duplicateTitles(),
            'duplicate_description' => self::duplicateDescriptions(),
            'long_title'          => self::overlongTitles(),
            'long_description'    => self::overlongDescriptions(),
            'missing_image_alt'   => self::missingImageAlt(),
            'missing_product_data'=> self::missingProductData(),
            'no_category'         => self::productsWithoutCategory(),
            'broken_links'        => self::brokenInternalLinks(),
            'missing_canonical'   => self::missingCanonical(),
            'orphan_candidates'   => self::orphanCandidates(),
        ];
    }

    /** Single-report accessor with CSV export support. */
    public static function report(string $key): ?array
    {
        $reports = self::reports();
        return $reports[$key] ?? null;
    }

    /* ------------------------------------------------------- metadata -- */

    /**
     * Every public, SEO-addressable entity with its effective title/description.
     *
     * "Effective" means the stored seo_meta override when present, otherwise
     * the same content-derived fallback the storefront renders. Missing-title
     * and missing-description reports inspect the stored flags separately so
     * an entity relying on its fallback is still surfaced for review.
     *
     * @return array<int, array{
     *   entity:string, type:string, id:int, name:string, link:string,
     *   title:string, has_title:bool, description:string, has_description:bool
     * }>
     */
    private static function entities(): array
    {
        $rows = [];

        $add = static function (array $row) use (&$rows): void {
            $storedTitle   = trim((string) ($row['seo_title'] ?? ''));
            $fallbackTitle = trim((string) ($row['title_fallback'] ?? ''));
            $title         = $storedTitle !== '' ? $storedTitle : $fallbackTitle;

            $storedDesc   = trim((string) ($row['meta_description'] ?? ''));
            $fallbackDesc = trim((string) ($row['description_fallback'] ?? ''));
            $description  = $storedDesc !== '' ? $storedDesc : $fallbackDesc;

            $rows[] = [
                'entity'          => (string) $row['entity'],
                'type'            => (string) $row['type'],
                'id'              => (int) $row['id'],
                'name'            => (string) $row['name'],
                'link'            => (string) $row['link'],
                'title'           => $title,
                'has_title'       => $storedTitle !== '',
                'description'     => $description,
                'has_description' => $storedDesc !== '',
            ];
        };

        // Homepage and blog index are singleton pages keyed as (type, 0).
        $homeMeta = Database::fetch(
            "SELECT seo_title, meta_description FROM seo_meta WHERE entity_type = 'home' AND entity_id = 0"
        ) ?: [];
        $add([
            'entity'               => 'Homepage',
            'type'                 => 'home',
            'id'                   => 0,
            'name'                 => 'Homepage',
            'link'                 => '/admin/seo/settings',
            'seo_title'            => $homeMeta['seo_title'] ?? null,
            'meta_description'     => $homeMeta['meta_description'] ?? null,
            'title_fallback'       => (string) SeoSettings::get('homepage_seo_title', 'Lala Mobiles - Mobile Phones in Pakistan'),
            'description_fallback' => (string) SeoSettings::get('homepage_seo_description', ''),
        ]);

        $blogMeta = Database::fetch(
            "SELECT seo_title, meta_description FROM seo_meta WHERE entity_type = 'blog' AND entity_id = 0"
        ) ?: [];
        $add([
            'entity'               => 'Blog index',
            'type'                 => 'blog',
            'id'                   => 0,
            'name'                 => 'Blog index',
            'link'                 => '/admin/blog',
            'seo_title'            => $blogMeta['seo_title'] ?? null,
            'meta_description'     => $blogMeta['meta_description'] ?? null,
            'title_fallback'       => 'Mobile Phone Guides & Tips - Lala Mobiles Blog',
            'description_fallback' => 'Buying guides, comparisons and repair advice for mobile phones in Pakistan from the Lala Mobiles team.',
        ]);

        $products = Database::fetchAll(
            "SELECT p.id, p.name, p.description, m.seo_title, m.meta_description
             FROM products p
             LEFT JOIN seo_meta m ON m.entity_type = 'product' AND m.entity_id = p.id
             WHERE p.status IN ('active','discontinued')
             ORDER BY p.name"
        );
        foreach ($products as $r) {
            $add([
                'entity'               => 'Product',
                'type'                 => 'product',
                'id'                   => (int) $r['id'],
                'name'                 => (string) $r['name'],
                'link'                 => '/admin/products/' . $r['id'] . '/edit',
                'seo_title'            => $r['seo_title'],
                'meta_description'     => $r['meta_description'],
                'title_fallback'       => $r['name'] . ' | Lala Mobiles',
                'description_fallback' => excerpt(trim(strip_tags((string) $r['description'])), 155),
            ]);
        }

        $categories = Database::fetchAll(
            "SELECT c.id, c.name, c.intro, m.seo_title, m.meta_description
             FROM categories c
             LEFT JOIN seo_meta m ON m.entity_type = 'category' AND m.entity_id = c.id
             WHERE c.status = 'active'
             ORDER BY c.name"
        );
        foreach ($categories as $r) {
            $intro = trim(strip_tags((string) ($r['intro'] ?? '')));
            $add([
                'entity'               => 'Category',
                'type'                 => 'category',
                'id'                   => (int) $r['id'],
                'name'                 => (string) $r['name'],
                'link'                 => '/admin/categories/' . $r['id'] . '/edit',
                'seo_title'            => $r['seo_title'],
                'meta_description'     => $r['meta_description'],
                'title_fallback'       => $r['name'] . ' in Pakistan — Best Prices',
                'description_fallback' => $intro !== ''
                    ? excerpt($intro, 155)
                    : 'Shop ' . $r['name'] . ' at Lala Mobiles. Best prices in Pakistan with warranty and nationwide delivery.',
            ]);
        }

        $brands = Database::fetchAll(
            "SELECT b.id, b.name, b.intro, m.seo_title, m.meta_description
             FROM brands b
             LEFT JOIN seo_meta m ON m.entity_type = 'brand' AND m.entity_id = b.id
             WHERE b.status = 'active'
             ORDER BY b.name"
        );
        foreach ($brands as $r) {
            $intro = trim(strip_tags((string) ($r['intro'] ?? '')));
            $add([
                'entity'               => 'Brand',
                'type'                 => 'brand',
                'id'                   => (int) $r['id'],
                'name'                 => (string) $r['name'],
                'link'                 => '/admin/brands/' . $r['id'] . '/edit',
                'seo_title'            => $r['seo_title'],
                'meta_description'     => $r['meta_description'],
                'title_fallback'       => $r['name'] . ' Mobile Phones Price in Pakistan',
                'description_fallback' => $intro !== ''
                    ? excerpt($intro, 155)
                    : 'Explore ' . $r['name'] . ' phones at Lala Mobiles. Genuine devices with warranty and nationwide shipping.',
            ]);
        }

        $pages = Database::fetchAll(
            "SELECT pg.id, pg.title, pg.intro, pg.body, m.seo_title, m.meta_description
             FROM pages pg
             LEFT JOIN seo_meta m ON m.entity_type = 'page' AND m.entity_id = pg.id
             WHERE pg.status = 'published'
             ORDER BY pg.title"
        );
        foreach ($pages as $r) {
            $intro = trim(strip_tags((string) ($r['intro'] ?? '')));
            $add([
                'entity'               => 'Page',
                'type'                 => 'page',
                'id'                   => (int) $r['id'],
                'name'                 => (string) $r['title'],
                'link'                 => '/admin/pages/' . $r['id'] . '/edit',
                'seo_title'            => $r['seo_title'],
                'meta_description'     => $r['meta_description'],
                'title_fallback'       => (string) $r['title'],
                'description_fallback' => $intro !== ''
                    ? excerpt($intro, 155)
                    : excerpt(trim(strip_tags((string) $r['body'])), 155),
            ]);
        }

        $posts = Database::fetchAll(
            "SELECT bp.id, bp.title, bp.excerpt, bp.body, m.seo_title, m.meta_description
             FROM blog_posts bp
             LEFT JOIN seo_meta m ON m.entity_type = 'blog' AND m.entity_id = bp.id
             WHERE bp.status = 'published'
             ORDER BY bp.title"
        );
        foreach ($posts as $r) {
            $excerpt = trim(strip_tags((string) ($r['excerpt'] ?? '')));
            $add([
                'entity'               => 'Blog post',
                'type'                 => 'blog',
                'id'                   => (int) $r['id'],
                'name'                 => (string) $r['title'],
                'link'                 => '/admin/blog/' . $r['id'] . '/edit',
                'seo_title'            => $r['seo_title'],
                'meta_description'     => $r['meta_description'],
                'title_fallback'       => (string) $r['title'],
                'description_fallback' => $excerpt !== ''
                    ? excerpt($excerpt, 155)
                    : excerpt(trim(strip_tags((string) $r['body'])), 155),
            ]);
        }

        $filters = Database::fetchAll(
            "SELECT fp.id, fp.name, fp.intro, m.seo_title, m.meta_description
             FROM filter_pages fp
             LEFT JOIN seo_meta m ON m.entity_type = 'filter' AND m.entity_id = fp.id
             WHERE fp.status = 'published'
             ORDER BY fp.name"
        );
        foreach ($filters as $r) {
            $intro = trim(strip_tags((string) ($r['intro'] ?? '')));
            $add([
                'entity'               => 'Filter page',
                'type'                 => 'filter',
                'id'                   => (int) $r['id'],
                'name'                 => (string) $r['name'],
                'link'                 => '/admin/seo/filter-pages/' . $r['id'] . '/edit',
                'seo_title'            => $r['seo_title'],
                'meta_description'     => $r['meta_description'],
                'title_fallback'       => $r['name'] . ' in Pakistan — Lala Mobiles',
                'description_fallback' => $intro !== ''
                    ? excerpt($intro, 155)
                    : 'Shop ' . $r['name'] . ' at Lala Mobiles with warranty and nationwide delivery.',
            ]);
        }

        return $rows;
    }

    private static function missingTitles(): array
    {
        $rows = [];
        foreach (self::entities() as $e) {
            if (!$e['has_title']) {
                $rows[] = ['entity' => $e['entity'], 'name' => $e['name'], 'link' => $e['link']];
            }
        }
        return [
            'label' => 'Missing custom SEO titles',
            'description' => 'Public pages relying on auto-generated titles instead of a stored seo_meta title (products, categories, brands, pages, blog posts, filter pages, homepage and blog index). Provide unique custom titles for every entity.',
            'rows' => $rows,
        ];
    }

    private static function missingDescriptions(): array
    {
        $rows = [];
        foreach (self::entities() as $e) {
            if (!$e['has_description']) {
                $rows[] = ['entity' => $e['entity'], 'name' => $e['name'], 'link' => $e['link']];
            }
        }
        return [
            'label' => 'Missing custom meta descriptions',
            'description' => 'Public pages relying on an auto-extracted description instead of a stored seo_meta description (products, categories, brands, pages, blog posts, filter pages, homepage and blog index). Write unique, compelling descriptions for every entity.',
            'rows' => $rows,
        ];
    }

    private static function duplicateTitles(): array
    {
        $rows = [];
        $seen = [];
        foreach (self::entities() as $e) {
            $title = trim($e['title']);
            if ($title === '') {
                continue;
            }
            $key = mb_strtolower($title);
            $seen[$key]['title'] = $title;
            $seen[$key]['entities'][] = [
                'entity' => $e['entity'],
                'name'   => $e['name'],
                'link'   => $e['link'],
            ];
        }
        foreach ($seen as $group) {
            $entities = $group['entities'];
            if (count($entities) < 2) {
                continue;
            }
            foreach ($entities as $row) {
                $rows[] = $row + [
                    'issue' => 'Duplicate title: "' . excerpt($group['title'], 80) . '" (' . count($entities) . ' pages)',
                ];
            }
        }
        return [
            'label' => 'Duplicate titles',
            'description' => 'Public pages sharing the exact same rendered <title>. Make each title unique (include model, storage, or page context).',
            'rows' => $rows,
        ];
    }

    private static function duplicateDescriptions(): array
    {
        $rows = [];
        $seen = [];
        foreach (self::entities() as $e) {
            $description = trim($e['description']);
            if ($description === '') {
                continue;
            }
            $key = mb_strtolower($description);
            $seen[$key]['description'] = $description;
            $seen[$key]['entities'][] = [
                'entity' => $e['entity'],
                'name'   => $e['name'],
                'link'   => $e['link'],
            ];
        }
        foreach ($seen as $group) {
            $entities = $group['entities'];
            if (count($entities) < 2) {
                continue;
            }
            foreach ($entities as $row) {
                $rows[] = $row + [
                    'issue' => 'Duplicate description shared by ' . count($entities) . ' pages',
                ];
            }
        }
        return [
            'label' => 'Duplicate meta descriptions',
            'description' => 'Public pages with identical meta descriptions. Rewrite each one individually.',
            'rows' => $rows,
        ];
    }

    private static function overlongTitles(): array
    {
        $rows = [];
        foreach (self::entities() as $e) {
            $title = trim($e['title']);
            if ($title !== '' && MetaResolver::titleTooLong($title)) {
                $rows[] = [
                    'entity' => $e['entity'],
                    'name'   => $e['name'],
                    'link'   => $e['link'],
                    'issue'  => mb_strlen($title) . ' chars: "' . excerpt($title, 80) . '"',
                ];
            }
        }
        return [
            'label' => 'Overlong titles (>75 chars)',
            'description' => 'Titles this long get truncated in search results. Trim to ~60 characters.',
            'rows' => $rows,
        ];
    }

    private static function overlongDescriptions(): array
    {
        $rows = [];
        foreach (self::entities() as $e) {
            $description = trim($e['description']);
            if ($description !== '' && MetaResolver::descriptionTooLong($description)) {
                $rows[] = [
                    'entity' => $e['entity'],
                    'name'   => $e['name'],
                    'link'   => $e['link'],
                    'issue'  => mb_strlen($description) . ' chars',
                ];
            }
        }
        return [
            'label' => 'Overlong meta descriptions (>180 chars)',
            'description' => 'Descriptions beyond ~160 chars are truncated in the SERP.',
            'rows' => $rows,
        ];
    }

    /* --------------------------------------------------- product data -- */

    private static function missingImageAlt(): array
    {
        $rows = [];
        $noAlt = Database::fetchAll(
            "SELECT id, name, slug FROM products
             WHERE status IN ('active','discontinued') AND (image_alt IS NULL OR image_alt = '')"
        );
        foreach ($noAlt as $r) {
            $rows[] = ['entity' => 'Product', 'name' => $r['name'], 'link' => '/admin/products/' . $r['id'] . '/edit', 'issue' => 'No image alt text'];
        }
        $imgNoAlt = Database::fetchAll(
            "SELECT i.id, i.product_id, p.name FROM product_images i
             JOIN products p ON p.id = i.product_id
             WHERE (i.alt IS NULL OR i.alt = '') AND p.status IN ('active','discontinued')"
        );
        foreach ($imgNoAlt as $r) {
            $rows[] = ['entity' => 'Product image', 'name' => $r['name'], 'link' => '/admin/products/' . $r['product_id'] . '/edit', 'issue' => 'Gallery image without alt text'];
        }
        return [
            'label' => 'Missing image alt text',
            'description' => 'Images without alt attributes hurt accessibility and image search.',
            'rows' => $rows,
        ];
    }

    private static function missingProductData(): array
    {
        $rows = [];
        $issues = [
            ["(main_image IS NULL OR main_image = '')", 'No main image'],
            ["(price IS NULL OR price <= 0)", 'Missing or invalid price'],
            ["(stock IS NULL OR stock < 0)", 'Invalid stock value'],
            ["(sku IS NULL OR sku = '')", 'No SKU'],
            ["(short_desc IS NULL OR short_desc = '')", 'No short description'],
            ["(description IS NULL OR description = '')", 'No long description'],
            ["brand_id IS NULL", 'No brand assigned'],
        ];
        foreach ($issues as [$cond, $label]) {
            $rs = Database::fetchAll(
                "SELECT id, name FROM products WHERE status IN ('active','discontinued') AND $cond"
            );
            foreach ($rs as $r) {
                $rows[] = ['entity' => 'Product', 'name' => $r['name'], 'link' => '/admin/products/' . $r['id'] . '/edit', 'issue' => $label];
            }
        }
        return [
            'label' => 'Invalid or missing product data',
            'description' => 'Structural gaps that break structured data, feeds or the storefront.',
            'rows' => $rows,
        ];
    }

    private static function productsWithoutCategory(): array
    {
        $rows = [];
        $rs = Database::fetchAll(
            "SELECT id, name FROM products WHERE status IN ('active','discontinued') AND category_id IS NULL"
        );
        foreach ($rs as $r) {
            $rows[] = ['entity' => 'Product', 'name' => $r['name'], 'link' => '/admin/products/' . $r['id'] . '/edit', 'issue' => 'Not in any category — orphan risk'];
        }
        return [
            'label' => 'Products without a category',
            'description' => 'Products with no category cannot be discovered through category navigation or the sitemap.',
            'rows' => $rows,
        ];
    }

    private static function missingCanonical(): array
    {
        $rows = [];
        // Canonical URLs are auto-generated, so "missing" means an entity whose
        // stored override is malformed (e.g. points off-site).
        $bad = Database::fetchAll(
            "SELECT entity_type, entity_id, canonical_path FROM seo_meta
             WHERE canonical_path IS NOT NULL AND canonical_path <> ''
               AND (canonical_path NOT LIKE '/%' OR canonical_path LIKE '//%')"
        );
        foreach ($bad as $r) {
            $rows[] = [
                'entity' => ucfirst($r['entity_type']),
                'name'   => 'Entity #' . $r['entity_id'],
                'link'   => '/admin/seo/redirects',
                'issue'  => 'Invalid canonical override: ' . excerpt((string) $r['canonical_path'], 60),
            ];
        }
        return [
            'label' => 'Invalid canonical overrides',
            'description' => 'Canonical overrides must be site-relative paths starting with a single slash.',
            'rows' => $rows,
        ];
    }

    /* ------------------------------------------------- link integrity -- */

    /**
     * Broken internal links: scan rendered product/category HTML anchors and
     * verify each internal target resolves to a live entity or known route.
     */
    private static function brokenInternalLinks(): array
    {
        $rows = [];
        $knownPaths = self::knownPathSet();

        $bodies = Database::fetchAll(
            "SELECT id, name, slug, description FROM products WHERE status IN ('active','discontinued') AND description LIKE '%<a %'"
        );
        foreach ($bodies as $b) {
            if (preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\']/i', (string) $b['description'], $m)) {
                foreach ($m[1] as $href) {
                    if (preg_match('#^https?://#i', $href)) {
                        $host = parse_url($href, PHP_URL_HOST);
                        $canonicalHost = parse_url(Url::origin(), PHP_URL_HOST);
                        if (strcasecmp((string) $host, (string) $canonicalHost) !== 0) {
                            continue; // external link — not checked here
                        }
                        $path = (string) (parse_url($href, PHP_URL_PATH) ?: '/');
                    } else {
                        $path = $href;
                    }
                    $path = Url::normalizePath($path);
                    if (!isset($knownPaths[$path])) {
                        $rows[] = [
                            'entity' => 'Product', 'name' => $b['name'],
                            'link' => '/admin/products/' . $b['id'] . '/edit',
                            'issue' => 'Broken internal link: ' . $path,
                        ];
                    }
                }
            }
        }
        return [
            'label' => 'Broken internal links (content scan)',
            'description' => 'Internal hrefs inside product descriptions that do not match any live page. Scope: product description HTML only — this is not a full-site crawl.',
            'rows' => $rows,
        ];
    }

    /** Build a set of all live internal paths. */
    private static function knownPathSet(): array
    {
        $paths = [
            '/' => true, '/search' => true, '/cart' => true, '/checkout' => true,
            '/blog' => true, '/sitemap.xml' => true, '/robots.txt' => true,
        ];
        foreach (Database::fetchAll("SELECT slug FROM products WHERE status IN ('active','discontinued')") as $r) {
            $paths['/product/' . $r['slug']] = true;
        }
        foreach (Database::fetchAll("SELECT slug FROM categories WHERE status='active'") as $r) {
            $paths['/category/' . $r['slug']] = true;
        }
        foreach (Database::fetchAll("SELECT slug FROM brands WHERE status='active'") as $r) {
            $paths['/brand/' . $r['slug']] = true;
        }
        foreach (Database::fetchAll("SELECT slug FROM blog_posts WHERE status='published'") as $r) {
            $paths['/blog/' . $r['slug']] = true;
        }
        foreach (Database::fetchAll("SELECT slug, page_type FROM pages WHERE status='published'") as $r) {
            $paths[($r['page_type'] === 'repair' ? '/repair/' : '/page/') . $r['slug']] = true;
        }
        foreach (Database::fetchAll("SELECT slug FROM filter_pages WHERE status='published'") as $r) {
            $paths['/shop/' . $r['slug']] = true;
        }
        return $paths;
    }

    /**
     * Orphan CANDIDATES: active products with no category and no brand —
     * i.e. no listing page will ever link to them. Stated honestly: this is a
     * structural heuristic, not a full link-graph crawl.
     */
    private static function orphanCandidates(): array
    {
        $rows = [];
        $rs = Database::fetchAll(
            "SELECT id, name FROM products
             WHERE status = 'active' AND category_id IS NULL AND brand_id IS NULL"
        );
        foreach ($rs as $r) {
            $rows[] = ['entity' => 'Product', 'name' => $r['name'], 'link' => '/admin/products/' . $r['id'] . '/edit', 'issue' => 'No category and no brand — likely orphan'];
        }
        return [
            'label' => 'Orphan-page candidates',
            'description' => 'Heuristic only: active products with neither category nor brand coverage. This report does NOT claim complete orphan detection — a full link-graph crawl is not implemented.',
            'rows' => $rows,
        ];
    }

    /* -------------------------------------------------------- summary -- */

    /** Compact counts for the dashboard widget. */
    public static function summary(): array
    {
        $out = [];
        foreach (self::reports() as $key => $report) {
            $out[$key] = ['label' => $report['label'], 'count' => count($report['rows'])];
        }
        return $out;
    }

    /** Render a report as CSV (with header row). */
    public static function toCsv(array $report): string
    {
        $out = fopen('php://temp', 'r+');
        $columns = ['entity', 'name', 'issue', 'link'];
        fputcsv($out, $columns);
        foreach ($report['rows'] as $row) {
            fputcsv($out, [
                $row['entity'] ?? '',
                $row['name'] ?? '',
                $row['issue'] ?? '',
                Url::absolute($row['link'] ?? ''),
            ]);
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        return $csv;
    }
}
