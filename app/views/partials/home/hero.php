<?php
/**
 * Homepage hero — full-viewport background video with a clean text overlay.
 *
 * The video is muted, loops seamlessly, and is paused for visitors who prefer
 * reduced motion or when it scrolls out of view. A poster image keeps the
 * first paint instant and works as a fallback when autoplay is blocked.
 *
 * @var array $slides      kept for backward compatibility (unused)
 * @var array $sectionCfg  section config
 */
$heroPoster = asset( 'img/hero/hero-tech-poster.jpg' );
$heroVideo  = asset( 'video/hero-tech.mp4' );
?>
<section class="hero-video" aria-labelledby="hero-heading">
    <video class="hero-video-media"
           data-hero-video-media
           autoplay muted loop playsinline
           preload="metadata"
           poster="<?= e( $heroPoster ) ?>"
           aria-hidden="true" tabindex="-1">
        <source src="<?= e( $heroVideo ) ?>" type="video/mp4">
    </video>

    <div class="hero-video-scrim" aria-hidden="true"></div>

    <div class="hero-video-inner">
        <div class="hero-video-copy">
            <p class="hero-video-badge">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 7l4.5 3.5L12 5l4.5 5.5L21 7l-1.6 11H4.6L3 7Zm4 9h10v1.5H7V16Z"/></svg>
                Premium Mobile Store in Pakistan
            </p>

            <h1 id="hero-heading" class="hero-video-title">
                Upgrade Your Tech.<br>
                <span class="hero-video-accent">Elevate Your Life.</span>
            </h1>

            <p class="hero-video-sub">
                Discover the latest smartphones, accessories and smart gadgets at unbeatable prices.
            </p>

            <div class="hero-video-actions">
                <a href="/category/smartphones" class="hero-video-btn hero-video-btn--primary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h2l2.4 12.3a1 1 0 0 0 1 .8h9.7a1 1 0 0 0 1-.8L21 8H6"/><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/></svg>
                    Shop Smartphones
                    <svg class="hero-video-btn-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                </a>
                <a href="/category/mobiles-tablets" class="hero-video-btn hero-video-btn--ghost">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="2.5" y="13" width="4" height="7" rx="1.6"/><rect x="17.5" y="13" width="4" height="7" rx="1.6"/></svg>
                    Explore Accessories
                    <svg class="hero-video-btn-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                </a>
            </div>

            <ul class="hero-video-trust">
                <li>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l7 4v6c0 4.4-3 8.3-7 9-4-.7-7-4.6-7-9V6l7-4z"/><path d="M9 12l2 2 4-4"/></svg>
                    Genuine Products
                </li>
                <li>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l2.4 5 5.6.8-4 3.9.9 5.5L12 20l-5 2.7 1-5.5-4-3.9L9.6 7 12 2z"/><path d="M9.5 12l1.8 1.8 3.4-3.6"/></svg>
                    Official Warranty
                </li>
                <li>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="17.5" cy="18" r="2"/></svg>
                    Nationwide Delivery
                </li>
            </ul>
        </div>
    </div>
</section>
