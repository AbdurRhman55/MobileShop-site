<?php
/**
 * Homepage hero — static full-bleed showcase banner.
 *
 * Uses the uploaded 16:9 artwork as a single, fast-loading image. The two
 * buttons baked into the artwork are exposed as real, accessible anchor
 * hotspots positioned in percentages so they stay pixel-aligned at every
 * viewport width.
 *
 * @var array $slides      kept for backward compatibility (unused)
 * @var array $sectionCfg  section config
 */
$heroImage = asset( 'img/hero/premium-tech-showcase.jpg' );
?>
<section class="hero-banner reveal" data-reveal aria-label="Featured highlights">
    <h1 class="sr-only">Upgrade Your Tech. Elevate Your Life. — Premium Mobile Store in Pakistan</h1>

    <div class="hero-banner-frame">
        <img src="<?= e( $heroImage ) ?>"
             alt="Upgrade your tech. Elevate your life. Discover the latest smartphones, accessories and smart gadgets at unbeatable prices."
             width="1672" height="941"
             loading="eager" fetchpriority="high" decoding="async"
             class="hero-banner-img" draggable="false">

        <a href="/category/smartphones" class="hero-hotspot hero-hotspot--shop" aria-label="Shop Smartphones">
            <span class="sr-only">Shop Smartphones</span>
        </a>
        <a href="/category/mobiles-tablets" class="hero-hotspot hero-hotspot--accessories" aria-label="Explore Accessories">
            <span class="sr-only">Explore Accessories</span>
        </a>
    </div>
</section>
