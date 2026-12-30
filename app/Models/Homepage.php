<?php

declare( strict_types = 1 );

namespace App\Models;

use App\Core\Database;
use App\Core\Config;

/**
* Homepage section data.
*
* Every section is database-driven and degrades gracefully: when a promo
* table has no rows ( fresh install ) the caller gets an empty array and the
* view simply skips the section. Nothing is ever fabricated.
*
* Ordering + enable/disable comes from homepage_sections ( section_key ). A
* section with no row there still renders, at the end, unless the whole
* section returns no items.
*/
final class Homepage {
    /** Default order for sections that have no homepage_sections row. */
    private const DEFAULT_ORDER = [
        'hero' => 0, 'trust' => 10, 'categories' => 20, 'audio' => 25, 'flash' => 30,
        'bestsellers' => 40, 'new-arrivals' => 50, 'brands' => 60,
        'banners' => 70, 'recommended' => 80, 'repairs' => 90,
        'reviews' => 100, 'newsletter' => 110,
    ];

    /**
    * Active, in-window hero slides ordered for display.
    *
    * @return array<int, array>
    */
    public static function heroSlides(): array {
        $now = self::nowSql();
        return Database::fetchAll(
            "SELECT * FROM hero_slides
             WHERE is_active = 1
               AND (starts_at IS NULL OR starts_at <= ?)
               AND (ends_at   IS NULL OR ends_at   >  ?)
             ORDER BY position ASC, id ASC",
            [ $now, $now ]
        );
    }

    /**
    * Active trust indicators.
    *
    * @return array<int, array>
    */
    public static function trustIndicators(): array {
        return Database::fetchAll(
            'SELECT * FROM trust_indicators WHERE is_active = 1 ORDER BY position ASC, id ASC'
        );
    }

    /**
    * Category tiles for the 'Shop by category' grid.
    *
    * Only categories that have at least one sellable product are returned,
    * so the grid never links to an empty page.
    *
    * @return array<int, array>
    */
    public static function categoryTiles( int $limit = 12 ): array {
        // Gather every active, non-root category that has stocked products in
        // its subtree, then drop pass-through wrappers (no own products and a
        // single child carrying the exact same count). This surfaces the real
        // shopping destinations (Smartphones, Samsung Phones, Infinix Phones,
        // Android Tablets) instead of one generic root tile.
        $rows = Database::fetchAll(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM products p
                      WHERE p.status = 'active' AND p.stock > 0 AND p.category_id = c.id) AS direct_count,
                    (SELECT COUNT(*) FROM products p
                      WHERE p.status = 'active' AND p.stock > 0
                        AND p.category_id IN (
                            SELECT cc.id FROM categories cc WHERE cc.id = c.id
                            UNION ALL
                            SELECT ch.id FROM categories ch WHERE ch.parent_id = c.id
                            UNION ALL
                            SELECT g.id FROM categories g JOIN categories ch ON g.parent_id = ch.id WHERE ch.parent_id = c.id
                        )) AS product_count,
                    (SELECT p.main_image FROM products p
                      WHERE p.status = 'active' AND p.stock > 0
                        AND p.main_image IS NOT NULL AND p.main_image <> ''
                        AND p.category_id IN (
                            SELECT cc.id FROM categories cc WHERE cc.id = c.id
                            UNION ALL
                            SELECT ch.id FROM categories ch WHERE ch.parent_id = c.id
                            UNION ALL
                            SELECT g.id FROM categories g JOIN categories ch ON g.parent_id = ch.id WHERE ch.parent_id = c.id
                        )
                      ORDER BY p.featured DESC, p.id DESC LIMIT 1) AS sample_image
             FROM categories c
             WHERE c.status = 'active' AND c.is_active = 1
               AND c.parent_id IS NOT NULL AND c.parent_id > 0
             ORDER BY product_count DESC, c.name ASC"
        );

        $activeChildren = [];
        foreach ( $rows as $row ) {
            $pid = (int) $row['parent_id'];
            $activeChildren[$pid][] = $row;
        }

        $out = [];
        foreach ( $rows as $row ) {
            $count = (int) $row['product_count'];
            if ( $count <= 0 ) {
                continue;
            }
            $children = $activeChildren[(int) $row['id']] ?? [];
            if ( (int) $row['direct_count'] === 0 && count( $children ) === 1
                 && (int) $children[0]['product_count'] === $count ) {
                continue;
            }
            $out[] = $row;
            if ( count( $out ) >= max( 1, $limit ) ) {
                break;
            }
        }

        return $out;
    }

    /** Audio products for the dedicated audio discovery strip. */
    public static function productsForCategory( string $slug, int $limit = 8 ): array {
        return Database::fetchAll(
            "WITH RECURSIVE category_tree AS (
                SELECT id FROM categories WHERE slug = ? AND status = 'active'
                UNION ALL
                SELECT child.id FROM categories child JOIN category_tree tree ON child.parent_id = tree.id
                WHERE child.status = 'active'
             )
             SELECT p.*, b.name AS brand_name, b.slug AS brand_slug
             FROM products p JOIN category_tree tree ON tree.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.status = 'active'
             ORDER BY p.featured DESC, p.published_at DESC, p.id DESC
             LIMIT " . max( 1, $limit ),
            [ $slug ]
        );
    }

    /**
    * Brands that actually stock products, for the trending-brands strip.
    *
    * @return array<int, array>
    */
    public static function brands( int $limit = 12 ): array {
        return Database::fetchAll(
            "SELECT b.*, COUNT(p.id) AS product_count
             FROM brands b
             JOIN products p
               ON p.brand_id = b.id
              AND p.status = 'active'
              AND p.stock > 0
             WHERE b.status = 'active'
             GROUP BY b.id
             ORDER BY product_count DESC, b.name ASC
             LIMIT " . max( 1, $limit )
        );
    }

    /**
    * Active promo banners for a location ( 'home', 'shop', … ), respecting the
    * campaign date window. Expired or scheduled-away banners never render.
    *
    * @return array<int, array>
    */
    public static function banners( string $location = 'home', int $limit = 6 ): array {
        $now = self::nowSql();
        return Database::fetchAll(
            "SELECT * FROM promo_banners
             WHERE is_active = 1
               AND location = ?
               AND (starts_at IS NULL OR starts_at <= ?)
               AND (ends_at   IS NULL OR ends_at   >  ?)
             ORDER BY position ASC, id ASC
             LIMIT " . max( 1, $limit ),
            [ $location, $now, $now ]
        );
    }

    /**
    * Blog posts that are published and recent.
    *
    * @return array<int, array>
    */
    public static function blogPosts( int $limit = 3 ): array {
        return Database::fetchAll(
            "SELECT * FROM blog_posts
             WHERE status = 'published'
             ORDER BY published_at DESC, id DESC
             LIMIT " . max( 1, $limit )
        );
    }

    /**
    * Ordered section config ( key -> row ) merged over DEFAULT_ORDER.
    *
    * @return array<string, array {
        title:?string, subtitle:?string, position:int, is_active:bool}
        >
        */
        public static function sectionConfig(): array {
            $rows = Database::fetchAll( 'SELECT * FROM homepage_sections' );
            $byKey = [];
            foreach ( $rows as $r ) {
                $byKey[ $r[ 'section_key' ] ] = [
                    'title'    => $r[ 'title' ],
                    'subtitle' => $r[ 'subtitle' ],
                    'position' => ( int ) $r[ 'position' ],
                    'is_active'=> ( bool ) $r[ 'is_active' ],
                ];
            }
            // Ensure every known section has an entry.
            foreach ( self::DEFAULT_ORDER as $key => $pos ) {
                if ( !isset( $byKey[ $key ] ) ) {
                    $byKey[ $key ] = [ 'title' => null, 'subtitle' => null, 'position' => $pos, 'is_active' => true ];
                }
            }
            return $byKey;
        }

        /**
        * Section keys in display order, filtered to the active ones.
        *
        * @return string[]
        */
        public static function activeSectionOrder(): array {
            $cfg = self::sectionConfig();
            $keys = [];
            foreach ( $cfg as $key => $c ) {
                if ( $c[ 'is_active' ] ) {
                    $keys[] = $key;
                }
            }
            usort( $keys, static function ( string $a, string $b ) use ( $cfg ): int {
                $d = $cfg[ $a ][ 'position' ] <=> $cfg[ $b ][ 'position' ];
                return $d !== 0 ? $d : ( self::DEFAULT_ORDER[ $a ] ?? 999 ) <=> ( self::DEFAULT_ORDER[ $b ] ?? 999 );
            }
        );
        return $keys;
    }

    /** Current time as a MySQL datetime in the app timezone. */
    private static function nowSql(): string {
        $tz = ( string ) Config::get( 'app.timezone', 'UTC' );
        try {
            $now = new \DateTimeImmutable( 'now', new \DateTimeZone( $tz ) );
            return $now->format( 'Y-m-d H:i:s' );
        } catch ( \Throwable ) {
            return date( 'Y-m-d H:i:s' );
        }
    }
}
