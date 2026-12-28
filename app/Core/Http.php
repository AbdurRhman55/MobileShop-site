<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Application exception carrying an HTTP status code.
 */
final class Http extends \RuntimeException
{
    public function __construct(
        private readonly int $status,
        string $message = '',
    ) {
        parent::__construct($message);
    }

    public function getStatusCode(): int
    {
        return $this->status;
    }

    /** Emit a full error response (404 / 410 / 500 …) and stop execution. */
    public static function errorResponse(int $status, string $message = ''): never
    {
        http_response_code($status);

        $titles = [
            404 => 'Page Not Found',
            410 => 'Page Removed',
            500 => 'Server Error',
        ];
        $title   = $titles[$status] ?? 'Error';
        $content = $message !== '' ? $message : 'The page you are looking for is unavailable.';

        // Error responses must never be indexed, and they still need the shared
        // storefront chrome + complete meta tags so they render as real pages.
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
            header('X-Robots-Tag: noindex, follow');
        }

        $siteName        = 'Lala Mobiles';
        $canonicalBase   = '';
        $ogImage         = 'https://www.lalamobiles.pk/img/og-default.png';
        $navCategories   = [];
        $cartCount       = 0;
        $wishlistCount   = 0;
        $siteTagline     = '';
        $googleVerification = '';
        $ga4Id           = '';
        $gtmId           = '';
        $consentRequired = false;
        $orgPhone        = '';
        $orgEmail        = '';
        $repairPages     = [];

        try {
            $siteName      = (string) \App\Seo\SeoSettings::get('site_name', 'Lala Mobiles');
            $canonicalBase = \App\Seo\Url::origin();
            $ogImage       = \App\Seo\Url::absolute('img/og-default.png');
            $navCategories = \App\Models\Catalog::navCategories();
            $cartCount     = \App\Models\Cart::count();
            $wishlistCount = \App\Models\Wishlist::count();
            $siteTagline   = (string) \App\Seo\SeoSettings::get('site_tagline', '');
            $googleVerification = \App\Seo\SeoSettings::googleVerificationMeta();
            $ga4Id         = \App\Seo\SeoSettings::ga4Id();
            $gtmId         = \App\Seo\SeoSettings::gtmId();
            $consentRequired = \App\Seo\SeoSettings::analyticsConsentRequired();
            $orgPhone      = (string) \App\Seo\SeoSettings::get('organization_phone', '');
            $orgEmail      = (string) \App\Seo\SeoSettings::get('organization_email', '');
            $repairPages   = \App\Models\Content::publishedRepairPages();
        } catch (\Throwable) {
            // Database unavailable: the layout still renders with safe defaults,
            // and header/footer DB calls fall through to the plain-text fallback.
        }

        $seoTitle   = $title . ' | ' . $siteName;
        $description = trim($content . ' Browse mobile phones, tablets and accessories at ' . $siteName . '.');
        if (function_exists('excerpt')) {
            $description = excerpt($description, 155);
        }
        $seo = [
            'title'       => $seoTitle,
            'description' => $description,
            'canonical'   => '',
            'robots'      => 'noindex,follow',
            'og'          => [
                'title'        => $seoTitle,
                'description'  => $description,
                'image'        => $ogImage,
                'image_width'  => 1200,
                'image_height' => 630,
                'image_alt'    => $title,
                'url'          => '',
                'type'         => 'website',
                'site_name'    => $siteName,
                'locale'       => 'en_PK',
            ],
            'twitter'     => [
                'card'        => 'summary_large_image',
                'title'       => $seoTitle,
                'description' => $description,
                'image'       => $ogImage,
            ],
            'custom_head' => '',
            'prev'        => null,
            'next'        => null,
        ];

        // Try the branded error view with the full shared layout data; fall back
        // to plain text if even that fails.
        try {
            echo View::render('errors/error', [
                'status'            => $status,
                'title'             => $title,
                'message'           => $content,
                'seo'               => $seo,
                'schemaScripts'     => '',
                'navCategories'     => $navCategories,
                'cartCount'         => $cartCount,
                'wishlistCount'     => $wishlistCount,
                'siteName'          => $siteName,
                'siteTagline'       => $siteTagline,
                'googleVerification'=> $googleVerification,
                'ga4Id'             => $ga4Id,
                'gtmId'             => $gtmId,
                'consentRequired'   => $consentRequired,
                'orgPhone'          => $orgPhone,
                'orgEmail'          => $orgEmail,
                'repairPages'       => $repairPages,
                'canonicalBase'     => $canonicalBase,
            ]);
        } catch (\Throwable) {
            if (!headers_sent()) {
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo "$status — $content";
        }
        exit;
    }
}
