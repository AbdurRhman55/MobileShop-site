<?php
/**
 * Shop-by-category — compact auto-scrolling marquee of category cards.
 *
 * Each card shows a real category image (stored image → representative product
 * image → bundled category illustration) plus the category name and count.
 * The track is duplicated and driven by assets/js/ui.js for a seamless loop
 * that pauses on hover/focus and supports mouse drag + touch/trackpad swipe.
 *
 * @var array $categories  categories with product_count (+ sample_image)
 */
if ( $categories === [] ) {
    return;
}

/**
 * Map a category slug/name to a bundled, category-related illustration used
 * when the stored image is missing or fails to load.
 */
$fallbackFor = static function ( array $c ): string {
    $haystack = strtolower( (string) ( $c['slug'] ?? '' ) . ' ' . (string) ( $c['name'] ?? '' ) );
    $rules = [
        'refurb'     => 'refurbished',
        'used'       => 'used',
        'tablet'     => 'tablets',
        'ipad'       => 'tablets',
        'earbud'     => 'audio',
        'airpod'     => 'audio',
        'headphone'  => 'audio',
        'speaker'    => 'audio',
        'microphone' => 'audio',
        'audio'      => 'audio',
        'sound'      => 'audio',
        'watch'      => 'smartwatch',
        'wearable'   => 'smartwatch',
        'band'       => 'smartwatch',
        'power bank' => 'powerbank',
        'powerbank'  => 'powerbank',
        'charger'    => 'charger',
        'cable'      => 'charger',
        'adapter'    => 'charger',
        'laptop'     => 'laptop',
        'computer'   => 'laptop',
        'macbook'    => 'laptop',
        'camera'     => 'camera',
        'drone'      => 'camera',
        'game'       => 'gaming',
        'console'    => 'gaming',
        'case'       => 'accessories',
        'cover'      => 'accessories',
        'protector'  => 'accessories',
        'glass'      => 'accessories',
        'accessor'   => 'accessories',
        'bag'        => 'accessories',
        'stand'      => 'accessories',
        'samsung'    => 'samsung',
        'iphone'     => 'iphone',
        'apple'      => 'iphone',
        'infinix'    => 'infinix',
        'tecno'      => 'tecno',
        'oppo'       => 'oppo',
        'vivo'       => 'vivo',
        'realme'     => 'realme',
        'xiaomi'     => 'xiaomi',
        'redmi'      => 'xiaomi',
        'poco'       => 'xiaomi',
    ];
    foreach ( $rules as $needle => $file ) {
        if ( str_contains( $haystack, $needle ) ) {
            return $file;
        }
    }
    return 'smartphones';
};

$viewAllUrl = '/category/smartphones';
?>
<section class="shell mt-10 md:mt-14 reveal" data-reveal aria-labelledby="categories-heading">
<?= \App\Core\View::partial( 'partials/section-head', [
    'key' => 'categories', 'fallback' => 'Shop by Category',
    'sectionCfg' => $sectionCfg, 'viewAllUrl' => $viewAllUrl,
] ) ?>

<div class="cat-marquee" data-cat-marquee tabindex="0" role="region" aria-label="Browse categories">
    <div class="cat-marquee-track" data-cat-track data-marquee-track>
        <?php foreach ( $categories as $c ):
            $name    = ( string ) ( $c['name'] ?? '' );
            $slug    = ( string ) ( $c['slug'] ?? '' );
            $key     = $fallbackFor( $c );
            $stored  = trim( ( string ) ( $c['image'] ?? '' ) );
            $sample  = trim( ( string ) ( $c['sample_image'] ?? '' ) );
            $primary = $stored !== '' ? $stored : $sample;
            $fallbackUrl = asset( 'img/categories/' . $key . '.svg' );
            $imgUrl  = $primary !== '' ? image_url( $primary ) : $fallbackUrl;
            $count   = ( int ) ( $c['product_count'] ?? 0 );
        ?>
        <div class="cat-slide">
            <a href="/category/<?= e( rawurlencode( $slug ) ) ?>" class="cat-card group">
                <span class="cat-card-media">
                    <img src="<?= e( $imgUrl ) ?>" alt="<?= e( $name ) ?>"
                         width="160" height="160" loading="lazy" decoding="async"
                         class="cat-card-img" draggable="false"
                         onerror="this.onerror=null;this.src='<?= e( $fallbackUrl ) ?>';">
                </span>
                <span class="cat-card-info">
                    <span class="cat-card-name"><?= e( $name ) ?></span>
                    <span class="cat-card-count"><?= $count ?> item<?= $count === 1 ? '' : 's' ?></span>
                </span>
            </a>
        </div>
        <?php endforeach; ?>
    </div>
</div>
</section>
