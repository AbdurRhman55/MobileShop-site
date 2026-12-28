<?php
/**
 * Product detail page — PriceOye-inspired layout on the Lala Mobiles design
 * system: compact gallery, colour tiles + storage chips, highlights, grouped
 * specifications, reviews and related products. Works the same on phones and
 * laptops; the first screen stays compact enough to show Add to Cart without
 * scrolling on a 390×844 phone.
 *
 * @var array $product @var array $images @var array $specs @var array $variants
 * @var ?array $selectedVariant @var array $reviews @var array $related
 * @var array $recent @var array $breadcrumbs @var float $effectivePrice
 * @var bool $discontinued @var ?float $salePrice  live campaign price, if any
 *
 * Integrity notes:
 *  - The struck-through reference price is only shown when it is genuinely
 *    higher than the price being charged.
 *  - 'Only N left' reflects the real stock count; we never invent scarcity.
 *  - Stock/discount state is computed server-side, not trusted from the client.
 *  - Ratings/reviews are only rendered from genuinely approved rows.
 *
 * Bank transfer details are NEVER shown here — customers get them in the
 * WhatsApp chat after they order (the WhatsApp buttons stay one tap away).
 */
use App\Models\Product;
use App\Models\Wishlist;

$p = $product;
$hasSchema = $product['rating_count'] > 0 && (float) $product['rating_avg'] > 0;

// ---- pricing -------------------------------------------------------------
$normalPrice  = (float) $product['price'];
$baseEffective = Product::effectivePrice($product);
// A live campaign price beats the product's own sale price, but only when it
// is genuinely lower — otherwise we keep the honest lower of the two. This is
// the BASE (configuration-independent) price of the product.
$basePriceEff = ($salePrice !== null && $salePrice < $baseEffective) ? $salePrice : $baseEffective;
// What THIS configuration costs = base + the selected variant's delta.
$price = $basePriceEff + ($selectedVariant !== null ? (float) $selectedVariant['price_delta'] : 0.0);
$hasSaving = $price < $normalPrice && $normalPrice > 0;
$saveAmount = $normalPrice - $price;
$savePct = $hasSaving ? (int) round((1 - $price / $normalPrice) * 100) : 0;

// ---- stock ---------------------------------------------------------------
// Stock of the configuration actually being shown (variant beats base).
$stock = $selectedVariant !== null ? (int) $selectedVariant['stock'] : (int) $product['stock'];
$isOut = $discontinued || $stock <= 0;
$lowStock = !$isOut && $stock <= 3;

// ---- "new" window ---------------------------------------------------------
$isNew = false;
if (!empty($product['published_at'])) {
    $ts = strtotime((string) $product['published_at']);
    $isNew = $ts !== false && $ts >= (time() - 86400 * 30);
}

$wishlisted = Wishlist::has((int) $product['id']);
$viewItemPayload = json_encode([
    'item_id'    => $product['sku'] ?: ('prod-' . $product['id']),
    'item_name'  => $product['name'],
    'value'      => $price,
    'currency'   => 'PKR',
    'category'   => $product['category_name'] ?? '',
], JSON_UNESCAPED_SLASHES);

$addCartPayload = json_encode([
    'item_id'   => $product['sku'] ?: ('prod-' . $product['id']),
    'item_name' => $product['name'],
    'price'     => $price,
], JSON_UNESCAPED_SLASHES);

// All gallery images, main first. image_url() normalizes the stored relative
// path (e.g. "img/products/x.svg") to a root-absolute "/img/products/x.svg".
$gallery = [
    ['path' => image_url($product['main_image']), 'alt' => $product['image_alt'] ?: $product['name']],
];
foreach ($images as $img) {
    if (!empty($img['path'])) {
        $gallery[] = [
            'path' => image_url($img['path']),
            'alt'  => $img['alt'] ?: ($product['name'] . ' — additional image'),
        ];
    }
}
// Drop duplicate shots (stock data often repeats the main photo) so the
// thumbnail rail — and the colour filter below — never show the same image twice.
$lmSeenPaths = [];
$gallery = array_values(array_filter($gallery, static function (array $g) use (&$lmSeenPaths): bool {
    if (isset($lmSeenPaths[$g['path']])) {
        return false;
    }
    $lmSeenPaths[$g['path']] = true;
    return true;
}));

// ---- colour helpers -------------------------------------------------------
// Colour phrase → swatch hex (mirrors COLOR_HEX in ui.js so tiles look the
// same server- and client-side). Unknown phrases fall back to a neutral chip.
$lmColorHex = [
    'black' => '#141414', 'graphite' => '#3c3f43', 'charcoal' => '#36393d', 'titanium' => '#8a8d91',
    'grey' => '#9aa0a6', 'gray' => '#9aa0a6', 'silver' => '#c9ced4', 'white' => '#f6f6f7', 'cream' => '#f3ead7',
    'blue' => '#2f6fed', 'navy' => '#1f3a68', 'green' => '#2e7d51', 'olive' => '#6b6f3a', 'mint' => '#a9dcc3',
    'red' => '#d33a3a', 'maroon' => '#7a2530', 'pink' => '#ec7fb0', 'purple' => '#7a5cf0', 'violet' => '#7a5cf0',
    'gold' => '#d9b45b', 'yellow' => '#ecc94b', 'orange' => '#e8843c', 'brown' => '#8a5a3b', 'beige' => '#e7ddc7',
    'lavender' => '#c7bde8', 'sandstone' => '#d9c3a1', 'bluegray' => '#8fa3b8',
    'cloud blue' => '#b8d4ec', 'forest green' => '#2f6b45', 'rose gold' => '#e0a899', 'blue gray' => '#8fa3b8',
];
$lmColorHexFor = function (string $phrase) use ($lmColorHex): string {
    $p = strtolower(trim($phrase));
    if ($p === '') return '#d7dbe2';
    if (isset($lmColorHex[$p])) return $lmColorHex[$p];
    $words = array_values(array_filter(preg_split('/[\s\/—–-]+/u', $p), fn($w) => $w !== ''));
    // Multi-word colour names first ("cloud blue", "rose gold").
    for ($i = count($words) - 2; $i >= 0; $i--) {
        $pair = $words[$i] . ' ' . $words[$i + 1];
        if (isset($lmColorHex[$pair])) return $lmColorHex[$pair];
    }
    // Then single words from the END: the colour name trails the config
    // ("8GB / 256GB — Titanium Black" → Black, not Titanium).
    for ($i = count($words) - 1; $i >= 0; $i--) {
        if (isset($lmColorHex[$words[$i]])) return $lmColorHex[$words[$i]];
    }
    return '#d7dbe2';
};
// How well an image (alt + path) matches a colour phrase — the same scoring
// ui.js uses client-side, so the server can pre-load the right photo.
$lmScore = function (array $img, string $phrase): int {
    $hay = strtolower($img['alt'] . ' ' . $img['path']);
    $p = strtolower(trim($phrase));
    if ($p === '') return 0;
    if (str_contains($hay, $p)) return 10 + substr_count($p, ' ') + 1;
    $hits = 0;
    preg_match_all('/[a-z0-9]+/', $p, $m);
    foreach (($m[0] ?? []) as $word) {
        if (strlen($word) >= 2 && str_contains($hay, $word)) $hits++;
    }
    return $hits;
};

// When a specific colour was requested (?variant=), front-load the gallery
// photo that actually shows that colour instead of the generic first shot.
if ($selectedVariant !== null) {
    $bestIdx = null;
    $bestScore = 0;
    foreach ($gallery as $i => $g) {
        $score = $lmScore($g, (string) $selectedVariant['label']);
        if ($score > $bestScore) {
            $bestScore = $score;
            $bestIdx = $i;
        }
    }
    if ($bestIdx !== null && $bestIdx > 0) {
        $matched = $gallery[$bestIdx];
        unset($gallery[$bestIdx]);
        array_unshift($gallery, $matched);
        $gallery = array_values($gallery);
    }
}

// ---- variant matrix (PriceOye-style colours + storage chips) -------------
// The schema stores flat variants (label + optional ram/storage/color). Derive
// a colour and a configuration for each so the page can render colour image
// tiles AND storage pills, while still selecting one real variant id.
$lmSplitLabel = static function (string $label): array {
    $parts = preg_split('/\s*(?:—|–|\s-\s)\s*/u', trim($label));
    if (!is_array($parts) || count($parts) < 2) return [];
    return array_values(array_filter(array_map('trim', $parts), static fn($s) => $s !== ''));
};
$lmColorNames = array_keys($lmColorHex);
usort($lmColorNames, static fn($a, $b) => strlen($b) <=> strlen($a));

$lmVariantColor = static function (array $v) use ($lmSplitLabel, $lmColorNames): string {
    $c = trim((string) ($v['color'] ?? ''));
    if ($c !== '') return $c;
    $label = trim((string) ($v['label'] ?? ''));
    $parts = $lmSplitLabel($label);
    if ($parts !== []) {
        $last = (string) end($parts);
        if ($last !== '') return $last;
    }
    $lower = strtolower($label);
    foreach ($lmColorNames as $name) {
        if (preg_match('/' . preg_quote($name, '/') . '\s*$/i', $lower)) {
            return ucwords(str_replace('-', ' ', $name));
        }
    }
    return '';
};
$lmVariantConfig = static function (array $v) use ($lmSplitLabel): string {
    $storage = trim((string) ($v['storage'] ?? ''));
    $ram = trim((string) ($v['ram'] ?? ''));
    if ($storage !== '' || $ram !== '') {
        if ($storage !== '' && $ram !== '') {
            $ramLabel = preg_match('/\bram\b/i', $ram) ? $ram : $ram . ' RAM';
            return $storage . ' - ' . $ramLabel;
        }
        if ($storage !== '') return $storage;
        return preg_match('/\bram\b/i', $ram) ? $ram : $ram . ' RAM';
    }
    $parts = $lmSplitLabel((string) ($v['label'] ?? ''));
    if ($parts !== []) return (string) $parts[0];
    return '';
};

$prodBase = (string) \App\Seo\SeoSettings::get('canonical_domain', 'https://www.lalamobiles.pk');
$prodPageUrl = rtrim($prodBase, '/') . '/product/' . $product['slug'];
$lmWaNumber = '923005970504';

$variantMatrix = [];
$colorGroups = [];
$configGroups = [];
$configHasStorage = false;
foreach ($variants as $v) {
    $vid = (int) $v['id'];
    $vLabel = (string) $v['label'];
    $vColor = $lmVariantColor($v);
    $vConfig = $lmVariantConfig($v);
    // Unparseable variant labels still get a selectable pill so no variant is
    // ever unreachable from the page.
    if ($vConfig === '' && $vColor === '') {
        $vConfig = $vLabel;
    }
    $vPrice = $basePriceEff + (float) $v['price_delta'];
    $vStock = (int) $v['stock'];
    $vSaving = ($vPrice < $normalPrice && $normalPrice > 0) ? ($normalPrice - $vPrice) : 0.0;
    $vPct = $vSaving > 0 ? (int) round((1 - $vPrice / $normalPrice) * 100) : 0;
    $vUrl = '/product/' . $product['slug'] . '?variant=' . $vid;
    $vWaMsg = rawurlencode(
        "Salam Lala Mobiles! I want to order / inquire about:\n*" . $product['name'] . "*\n"
        . "Variant: " . $vLabel . "\nPrice: " . number_format($vPrice) . " PKR\nLink: " . rtrim($prodBase, '/') . $vUrl
    );
    $colorKey = $vColor !== '' ? strtolower($vColor) : '';
    $configKey = $vConfig !== '' ? strtolower($vConfig) : '';
    $variantMatrix[$vid] = [
        'id'             => $vid,
        'label'          => $vLabel,
        'color_key'      => $colorKey,
        'color_label'    => $vColor,
        'config_key'     => $configKey,
        'config_label'   => $vConfig,
        'price'          => (int) round($vPrice),
        'price_display'  => price($vPrice),
        'normal_display' => price($normalPrice),
        'has_saving'     => $vSaving > 0,
        'save_pct'       => $vPct,
        'save_display'   => price($vSaving),
        'stock'          => $vStock,
        'in_stock'       => $vStock > 0 && !$discontinued,
        'url'            => $vUrl,
        'wa'             => 'https://wa.me/' . $lmWaNumber . '?text=' . $vWaMsg,
    ];
    if ($colorKey !== '') {
        if (!isset($colorGroups[$colorKey])) {
            $bestImg = $gallery[0]['path'];
            $bestScore = 0;
            foreach ($gallery as $g) {
                $sc = $lmScore($g, $vColor);
                if ($sc > $bestScore) { $bestScore = $sc; $bestImg = $g['path']; }
            }
            $colorGroups[$colorKey] = [
                'key' => $colorKey, 'label' => $vColor, 'image' => $bestImg,
                'variants' => [], 'stock' => 0, 'active' => false, 'href' => $vUrl,
            ];
        }
        $colorGroups[$colorKey]['variants'][] = $vid;
        $colorGroups[$colorKey]['stock'] += $vStock;
    }
    if ($configKey !== '') {
        if (!isset($configGroups[$configKey])) {
            $configGroups[$configKey] = [
                'key' => $configKey, 'label' => $vConfig,
                'variants' => [], 'stock' => 0, 'active' => false, 'href' => $vUrl,
            ];
        }
        $configGroups[$configKey]['variants'][] = $vid;
        $configGroups[$configKey]['stock'] += $vStock;
        if (preg_match('/\d+\s*(gb|tb)\b/i', $vConfig)) $configHasStorage = true;
    }
    if ($selectedVariant !== null && (int) $selectedVariant['id'] === $vid) {
        if ($colorKey !== '') $colorGroups[$colorKey]['active'] = true;
        if ($configKey !== '') $configGroups[$configKey]['active'] = true;
    }
}

$selectedColorKey = '';
$selectedConfigKey = '';
if ($selectedVariant !== null) {
    $selId = (int) $selectedVariant['id'];
    if (isset($variantMatrix[$selId])) {
        $selectedColorKey = $variantMatrix[$selId]['color_key'];
        $selectedConfigKey = $variantMatrix[$selId]['config_key'];
    }
}
// No-JS fallback links: each tile points at the best matching variant for the
// currently selected other option (in-stock preferred, else first match).
$lmPickHref = static function (array $vids, string $otherAttr, string $otherVal) use ($variantMatrix): string {
    $preferred = [];
    $inStock = [];
    foreach ($vids as $vid) {
        $m = $variantMatrix[$vid] ?? null;
        if (!$m) continue;
        if ($otherVal !== '' && $m[$otherAttr] === $otherVal) $preferred[] = $m;
        if ($m['in_stock']) $inStock[] = $m;
    }
    $list = $preferred !== [] ? $preferred : ($inStock !== [] ? $inStock : []);
    if ($list === []) {
        $first = $variantMatrix[$vids[0]] ?? null;
        return $first ? $first['url'] : '#';
    }
    $inStockPreferred = array_values(array_filter($list, static fn($m) => $m['in_stock']));
    return $inStockPreferred[0]['url'] ?? $list[0]['url'];
};
foreach ($colorGroups as &$cg) {
    $cg['href'] = $lmPickHref($cg['variants'], 'config_key', $selectedConfigKey);
    $cg['soldout'] = $cg['stock'] <= 0;
}
unset($cg);
foreach ($configGroups as &$gg) {
    $gg['href'] = $lmPickHref($gg['variants'], 'color_key', $selectedColorKey);
    $gg['soldout'] = $gg['stock'] <= 0;
}
unset($gg);

$showColorTiles = count($colorGroups) > 1;
$showConfigChips = count($configGroups) > 1;
$configHeading = $configHasStorage ? 'Storage' : 'Configuration';
$activeColorLabel = $selectedColorKey !== '' && isset($colorGroups[$selectedColorKey])
    ? $colorGroups[$selectedColorKey]['label'] : '';
$activeConfigLabel = $selectedConfigKey !== '' && isset($configGroups[$selectedConfigKey])
    ? $configGroups[$selectedConfigKey]['label'] : '';

// WhatsApp deep link for the configuration currently on screen.
$waPageMsg = rawurlencode(
    "Salam Lala Mobiles! I want to order / inquire about:\n*" . $product['name'] . "*\n"
    . ($selectedVariant !== null ? 'Variant: ' . $selectedVariant['label'] . "\n" : '')
    . 'Price: ' . number_format($price) . " PKR\nLink: {$prodPageUrl}"
);
$waProductUrl = 'https://wa.me/' . $lmWaNumber . '?text=' . $waPageMsg;

// Group specs by their group label (order preserved from the model).
$specGroups = [];
foreach ($specs as $spec) {
    $specGroups[$spec['spec_group']][] = $spec;
}
// Present groups in the order shoppers expect (PriceOye-style): general
// overview, display, performance, camera, battery, connectivity, build.
$specOrder = ['General' => 0, 'Display' => 1, 'Performance' => 2, 'Camera' => 3, 'Battery' => 4, 'Connectivity' => 5, 'Build' => 6];
uksort($specGroups, static function (string $a, string $b) use ($specOrder): int {
    $ia = $specOrder[$a] ?? 99;
    $ib = $specOrder[$b] ?? 99;
    return $ia === $ib ? strcasecmp($a, $b) : $ia <=> $ib;
});

// Key spec bullets (Display / RAM / Battery / Camera) like PriceOye's row.
$lmKeySpecDefs = [
    ['key' => 'display', 'label' => 'Display', 'pattern' => '/\bdisplay\b|\bscreen\b/i'],
    ['key' => 'ram', 'label' => 'RAM', 'pattern' => '/\bram\b/i'],
    ['key' => 'battery', 'label' => 'Battery', 'pattern' => '/\bbattery\b/i'],
    ['key' => 'camera', 'label' => 'Back Camera', 'pattern' => '/back camera|rear camera|main camera|primary camera/i'],
];
$keySpecs = [];
foreach ($lmKeySpecDefs as $def) {
    $hit = null;
    foreach ($specs as $s) {
        $label = (string) $s['spec_label'];
        $group = (string) ($s['spec_group'] ?? '');
        $hay = $label . ' ' . $group;
        $ok = false;
        if ($def['key'] === 'display') {
            $ok = (bool) preg_match('/\bdisplay\b|\bscreen\b/i', $hay);
        } elseif ($def['key'] === 'ram') {
            $ok = (bool) preg_match('/\bram\b/i', $label);
        } elseif ($def['key'] === 'battery') {
            $ok = (bool) preg_match('/\bbattery\b/i', $hay);
        } else {
            $ok = (bool) preg_match('/\b(?:back|rear|main|primary)\s*camera\b/i', $label)
                || (bool) preg_match('/^(?:main|back|rear|primary)$/i', trim($label));
        }
        if ($ok) { $hit = $s; break; }
    }
    if ($hit === null && $def['key'] === 'camera') {
        foreach ($specs as $s) {
            if (preg_match('/camera/i', (string) $s['spec_label'] . ' ' . (string) ($s['spec_group'] ?? ''))) { $hit = $s; break; }
        }
    }
    if ($hit === null && $def['key'] === 'ram' && $selectedVariant !== null && !empty($selectedVariant['ram'])) {
        $keySpecs[] = ['key' => 'ram', 'label' => 'RAM', 'value' => (string) $selectedVariant['ram']];
        continue;
    }
    if ($hit !== null) {
        $keySpecs[] = ['key' => $def['key'], 'label' => $def['label'], 'value' => (string) $hit['spec_value']];
    }
}
$showKeySpecs = count($keySpecs) >= 2;
$hasOverview = trim((string) ($product['description'] ?? '')) !== '' || trim((string) ($product['short_desc'] ?? '')) !== '';
$hasSpecsSection = $specGroups !== [] || $showKeySpecs;

$pdpTabs = [];
if ($hasOverview) $pdpTabs[] = ['id' => 'pdp-overview', 'label' => 'Highlights'];
if ($hasSpecsSection) $pdpTabs[] = ['id' => 'pdp-specs', 'label' => 'Specifications'];
$pdpTabs[] = ['id' => 'pdp-reviews', 'label' => 'Reviews'];
if ($related !== []) $pdpTabs[] = ['id' => 'pdp-related', 'label' => 'Related'];
if ($recent !== []) $pdpTabs[] = ['id' => 'pdp-recent', 'label' => 'Recently Viewed'];
$showTabs = count($pdpTabs) >= 2;

$compareIds = array_map('intval', (array) ($_SESSION['compare_ids'] ?? []));
$isCompared = in_array((int) $product['id'], $compareIds, true);

$ratingCounts = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
foreach ($reviews as $rv) {
    $rInt = max(1, min(5, (int) $rv['rating']));
    $ratingCounts[$rInt]++;
}
$reviewTotal = count($reviews);
$ratingAvg = (float) $product['rating_avg'];
$ratingCount = (int) $product['rating_count'];
$hasRatings = $ratingCount > 0 && $ratingAvg > 0;

$pdpTrust = [
    ['icon' => 'genuine', 'cls' => 'bg-jade-50 text-jade-600', 'title' => '100% Genuine', 'detail' => 'Verified IMEI · sealed box'],
    ['icon' => 'warranty', 'cls' => 'bg-gold-50 text-gold-600', 'title' => 'Official Warranty', 'detail' => 'As per brand policy'],
    ['icon' => 'truck', 'cls' => 'bg-electric-50 text-electric-600', 'title' => 'Fast Delivery', 'detail' => 'Nationwide in 24–48h'],
    ['icon' => 'return', 'cls' => 'bg-violet-50 text-violet-600', 'title' => '7-Day Returns', 'detail' => 'On sealed products'],
];

$pdpIcon = static function (string $name, string $cls = 'h-5 w-5') use ($pdpTrust): string {
    $paths = [
        'display'  => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
        'ram'      => '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 9h6v6H9zM9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
        'battery'  => '<rect x="2" y="7" width="17" height="10" rx="2"/><path d="M22 11v2M6 10v4M10 10v4"/>',
        'camera'   => '<path d="M4 8h3l1.5-2h7L17 8h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1Z"/><circle cx="12" cy="13" r="3.2"/>',
        'genuine'  => '<path d="M12 2l7 4v6c0 4.4-3 8.3-7 9-4-.7-7-4.6-7-9V6l7-4z"/><path d="m9 12 2 2 4-4"/>',
        'warranty' => '<path d="M12 2l7 4v6c0 4.4-3 8.3-7 9-4-.7-7-4.6-7-9V6l7-4z"/><path d="M12 8v4l2.5 1.5"/>',
        'truck'    => '<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'return'   => '<path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5"/>',
        'share'    => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 10.5 6.8-4M8.6 13.5l6.8 4"/>',
        'check'    => '<path d="M20 6 9 17l-5-5"/>',
        'fast'     => '<path d="M13 2 4 14h6l-1 8 9-12h-6l1-8Z"/>',
        'heart'    => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>',
        'cart'     => '<path d="M3 4h2l2.4 12.3a1 1 0 0 0 1 .8h9.7a1 1 0 0 0 1-.8L21 8H6"/><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/>',
        'compare'  => '<path d="M4 7h16M4 17h16M8 4 4 7l4 3M16 14l4 3-4 3"/>',
        'shield'   => '<path d="M12 2l7 4v6c0 4.4-3 8.3-7 9-4-.7-7-4.6-7-9V6l7-4z"/>',
        'specs'    => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        'review'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="m12 7 1.2 2.5 2.8.4-2 2 .5 2.8-2.5-1.3-2.5 1.3.5-2.8-2-2 2.8-.4L12 7z"/>',
        'chev-down'=> '<path d="m6 9 6 6 6-6"/>',
        'chev-left'=> '<path d="m15 6-6 6 6 6"/>',
        'chev-right'=>'<path d="m9 6 6 6-6 6"/>',
        'close'    => '<path d="m18 6-12 12M6 6l12 12"/>',
        'star'     => '<path d="m12 3 2.6 5.6 6 .8-4.4 4.2 1.1 6L12 16.8 6.7 19.6l1.1-6L3.4 9.4l6-.8L12 3Z"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="' . e($cls) . '" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
};
$waIcon = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2zm.01 1.67c4.54 0 8.24 3.7 8.24 8.24 0 2.2-.86 4.27-2.42 5.82-1.55 1.56-3.62 2.42-5.82 2.42-1.42 0-2.81-.37-4.04-1.08l-.29-.17-3.01.79.8-2.93-.19-.3a8.21 8.21 0 0 1-1.26-4.31c0-4.54 3.7-8.24 8.24-8.24zm4.52 11.66c-.25-.13-1.47-.72-1.7-.81-.23-.08-.39-.13-.56.13-.17.25-.64.81-.79.97-.14.17-.29.19-.54.06-.25-.13-1.06-.39-2.02-1.25-.75-.67-1.26-1.5-1.4-1.76-.15-.25-.02-.39.11-.51.11-.11.25-.29.38-.44.13-.14.17-.25.25-.42.08-.17.04-.31-.02-.44-.06-.13-.56-1.35-.77-1.85-.2-.49-.41-.42-.56-.43h-.48c-.17 0-.44.06-.67.31-.23.25-.88.86-.88 2.1 0 1.24.9 2.44 1.03 2.61.13.17 1.77 2.7 4.29 3.79.6.26 1.07.41 1.43.53.6.19 1.15.16 1.58.1.48-.07 1.47-.6 1.68-1.18.21-.58.21-1.08.15-1.18-.06-.1-.23-.17-.48-.29z"/></svg>';
?>
<article class="pdp-page" data-ga-view-item="<?= e($viewItemPayload) ?>">
    <!-- ====================== Breadcrumb + H1 strip ====================== -->
    <div class="pdp-topstrip">
        <div class="shell">
            <nav aria-label="Breadcrumb">
                <ol class="pdp-breadcrumb">
                    <?php foreach ($breadcrumbs as $i => $crumb): ?>
                    <li class="flex min-w-0 items-center gap-1.5<?= $i === count($breadcrumbs) - 1 ? ' truncate' : ' shrink-0' ?>">
                        <?php if ($i > 0): ?><span aria-hidden="true" class="text-line">›</span><?php endif; ?>
                        <?php if ($i === count($breadcrumbs) - 1): ?>
                        <span aria-current="page" class="truncate text-ink"><?= e($crumb[0]) ?></span>
                        <?php else: ?>
                        <a href="<?= e($crumb[1]) ?>" class="hover:text-electric-600"><?= e($crumb[0]) ?></a>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ol>
            </nav>
            <h1 class="pdp-topstrip-title">Buy <?= e($product['name']) ?> Price in Pakistan</h1>
        </div>
    </div>

    <div class="shell">
        <!-- ========================= Main product ========================= -->
        <div class="mt-3 grid min-w-0 gap-4 md:mt-5 lg:grid-cols-12 lg:gap-8">

            <!-- ============================ Gallery ============================ -->
            <!-- Mobile: compact stage + right thumbnail rail. Desktop: stage above, thumbnail row below. -->
            <div class="pdp-gallery min-w-0 lg:col-span-7" data-gallery>
                <div class="flex gap-2 lg:flex-col lg:gap-3">
                    <div id="gallery-stage" class="pdp-stage relative min-w-0">
                        <img id="gallery-main"
                             src="<?= e($gallery[0]['path']) ?>"
                             alt="<?= e(($gallery[0]['alt'] ?? '') !== '' ? $gallery[0]['alt'] : $product['name']) ?>"
                             width="960" height="960" loading="eager"
                             fetchpriority="high" decoding="async"
                             data-gallery-main
                             class="pdp-stage-img">

                        <span class="absolute top-2.5 left-2.5 z-[2] flex flex-col items-start gap-1.5">
                            <?php if ($savePct > 0): ?>
                            <span class="badge badge-sale px-2.5 py-1 text-[11px]">-<?= $savePct ?>%</span>
                            <?php endif; ?>
                            <?php if ($isNew): ?>
                            <span class="badge badge-new px-2.5 py-1 text-[11px]">New</span>
                            <?php endif; ?>
                            <?php if ($discontinued): ?>
                            <span class="badge bg-navy-900/90 text-white px-2.5 py-1 text-[11px]">Discontinued</span>
                            <?php endif; ?>
                        </span>

                        <span class="pdp-counter" data-gallery-counter>1 / <?= count($gallery) ?></span>

                        <?php if (count($gallery) > 1): ?>
                        <button type="button" class="pdp-stage-nav left-2.5" data-gallery-prev aria-label="Previous image">
                            <?= $pdpIcon('chev-left', 'h-5 w-5') ?>
                        </button>
                        <button type="button" class="pdp-stage-nav right-2.5" data-gallery-next aria-label="Next image">
                            <?= $pdpIcon('chev-right', 'h-5 w-5') ?>
                        </button>
                        <?php endif; ?>
                    </div>

                    <?php if (count($gallery) > 1): ?>
                    <ul class="pdp-thumbs" aria-label="Product images">
                        <?php foreach ($gallery as $i => $g): ?>
                        <li class="shrink-0">
                            <button type="button" class="pdp-thumb<?= $i === 0 ? ' is-active' : '' ?>"
                                    data-gallery-thumb data-src="<?= e($g['path']) ?>" data-alt="<?= e($g['alt']) ?>"
                                    aria-label="View image <?= $i + 1 ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>">
                                <img src="<?= e($g['path']) ?>" alt="<?= e(($g['alt'] ?? '') !== '' ? $g['alt'] : $product['name'] . ' image ' . ($i + 1)) ?>" width="96" height="96" loading="lazy" decoding="async">
                            </button>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ============================= Summary =========================== -->
            <?php
            $stockPillState = $isOut ? 'out' : 'in';
            $stockLabel = $discontinued ? 'Discontinued' : ($isOut ? 'Out of stock' : 'In stock');
            ?>
            <div class="pdp-summary min-w-0 lg:col-span-5">
                <div class="pdp-buybox" data-stock-state="<?= $isOut ? 'out' : 'in' ?>" data-stock-ready="1">

                    <div class="pdp-brandrow">
                        <?php if (!empty($product['brand_name'])): ?>
                        <a href="/brand/<?= e($product['brand_slug']) ?>"><?= e($product['brand_name']) ?></a>
                        <?php endif; ?>
                        <?php if (!empty($product['category_name'])): ?>
                        <?php if (!empty($product['brand_name'])): ?><span class="sep" aria-hidden="true">•</span><?php endif; ?>
                        <a href="/category/<?= e($product['category_slug']) ?>" class="text-ink-muted hover:text-electric-600"><?= e($product['category_name']) ?></a>
                        <?php endif; ?>
                        <?php if ($discontinued): ?>
                        <span class="sep" aria-hidden="true">•</span><span class="text-amber-600">Discontinued</span>
                        <?php endif; ?>
                    </div>

                    <h2 class="pdp-title"><?= e($product['name']) ?></h2>

                    <div class="pdp-meta-row">
                        <a href="#pdp-reviews" class="pdp-rating-pill" aria-label="Read customer reviews">
                            <?php
                            $showCount = true;
                            $sizeClass = 'h-3.5 w-3.5';
                            include BASE_PATH . '/app/views/partials/stars.php';
                            $sizeClass = 'h-4 w-4';
                            ?>
                        </a>
                        <span class="pdp-stock" data-stock-pill data-state="<?= $stockPillState ?>">
                            <span class="pdp-stock-dot" aria-hidden="true"></span>
                            <span data-stock-label><?= e($stockLabel) ?></span>
                        </span>
                        <?php if ($lowStock): ?>
                        <span class="pdp-lowstock" data-low-stock>Only <?= $stock ?> left in stock</span>
                        <?php else: ?>
                        <span class="pdp-lowstock" data-low-stock hidden></span>
                        <?php endif; ?>
                        <span class="pdp-fast"><?= $pdpIcon('fast', 'h-3 w-3') ?> Fast Delivery</span>
                    </div>

                    <!-- Price -->
                    <div class="pdp-price-row">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                <span class="pdp-price<?= $hasSaving ? ' is-sale' : '' ?>"
                                      data-price-main data-price-value="<?= (int) round($price) ?>"><?= price($price) ?></span>
                                <span class="pdp-oldprice" data-old-price<?= $hasSaving ? '' : ' hidden' ?>><?= price($normalPrice) ?></span>
                                <span class="pdp-off" data-save-pct<?= $hasSaving && $savePct > 0 ? '' : ' hidden' ?>><?= $savePct ?>% OFF</span>
                            </div>
                            <p class="pdp-save-note" data-save-note<?= $hasSaving ? '' : ' hidden' ?>>You save <?= price($saveAmount) ?></p>
                        </div>
                        <button type="button" class="pdp-share" data-share aria-label="Share this product" title="Share">
                            <?= $pdpIcon('share', 'h-4.5 w-4.5') ?>
                        </button>
                    </div>

                    <?php if (!empty($product['warranty']) || !empty($product['condition'])): ?>
                    <p class="pdp-submeta">
                        <?php if (!empty($product['warranty'])): ?><span><?= e($product['warranty']) ?></span><?php endif; ?>
                        <?php if (!empty($product['condition'])): ?><span><?= e(ucfirst((string) $product['condition'])) ?></span><?php endif; ?>
                    </p>
                    <?php endif; ?>

                    <?php if ($showColorTiles): ?>
                    <!-- Colours — image tiles, tap to switch gallery + price in place -->
                    <div class="pdp-option-block" data-color-options>
                        <div class="pdp-option-head">
                            <span class="pdp-option-label">Colours</span>
                            <span class="pdp-option-selected" data-selected-color-name><?= e($activeColorLabel) ?></span>
                        </div>
                        <div class="pdp-colors no-scrollbar" role="group" aria-label="Colour">
                            <?php foreach ($colorGroups as $c): ?>
                            <a href="<?= e($c['href']) ?>"
                               class="pdp-color<?= $c['active'] ? ' is-active' : '' ?><?= $c['soldout'] ? ' is-soldout' : '' ?>"
                               data-variant-choice data-color-key="<?= e($c['key']) ?>" data-label="<?= e($c['label']) ?>"
                               <?= $c['active'] ? 'aria-current="true"' : '' ?>
                               title="<?= e($c['label']) ?>">
                                <span class="pdp-color-thumb">
                                    <img src="<?= e($c['image']) ?>" alt="<?= e($product['name'] . ' in ' . $c['label']) ?>"
                                         width="120" height="120" loading="lazy" decoding="async">
                                    <?php if ($c['soldout']): ?><span class="pdp-soldout">Sold Out</span><?php endif; ?>
                                </span>
                                <span class="pdp-color-name"><?= e($c['label']) ?></span>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($showConfigChips): ?>
                    <!-- Storage / configuration chips -->
                    <div class="pdp-option-block" data-config-options>
                        <div class="pdp-option-head">
                            <span class="pdp-option-label"><?= e($configHeading) ?></span>
                            <span class="pdp-option-selected" data-selected-config-name><?= e($activeConfigLabel) ?></span>
                        </div>
                        <div class="pdp-configs no-scrollbar" role="group" aria-label="<?= e($configHeading) ?>">
                            <?php foreach ($configGroups as $c): ?>
                            <a href="<?= e($c['href']) ?>"
                               class="pdp-config<?= $c['active'] ? ' is-active' : '' ?><?= $c['soldout'] ? ' is-soldout' : '' ?>"
                               data-variant-choice data-config-key="<?= e($c['key']) ?>" data-label="<?= e($c['label']) ?>"
                               <?= $c['active'] ? 'aria-current="true"' : '' ?>>
                                <span><?= e($c['label']) ?></span>
                                <?php if ($c['soldout']): ?><small>Sold out</small><?php endif; ?>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Add to Cart / wishlist / WhatsApp — one row on phones -->
                    <div class="pdp-cta-row">
                        <?php if (!$isOut || $variants !== []): ?>
                        <form id="product-cart-form" method="post" action="/cart/add" class="pdp-cart-form"
                              data-ga-add-to-cart="<?= e($addCartPayload) ?>">
                            <?= \App\Core\Csrf::field() ?>
                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                            <!-- Always rendered: colour/storage tiles update it in place. -->
                            <input type="hidden" name="variant_id" value="<?= $selectedVariant !== null ? (int) $selectedVariant['id'] : '' ?>" data-variant-input>

                            <label for="qty" class="sr-only">Quantity</label>
                            <div class="pdp-qty">
                                <button type="button" data-qty-dec aria-label="Decrease quantity">−</button>
                                <input type="number" id="qty" name="quantity" value="1" min="1" max="<?= max(1, min(10, $stock)) ?>"
                                       data-qty-input>
                                <button type="button" data-qty-inc aria-label="Increase quantity">+</button>
                            </div>

                            <button type="submit" class="pdp-add-btn" data-variant-add<?= $isOut ? ' disabled' : '' ?>>
                                <?= $pdpIcon('cart', 'h-4 w-4') ?>
                                <span>Add to Cart</span>
                            </button>
                        </form>
                        <?php else: ?>
                        <button type="button" disabled class="btn btn-ghost btn-md min-w-0 flex-1 opacity-60 cursor-not-allowed">
                            <?= $discontinued ? 'Discontinued' : 'Out of stock' ?>
                        </button>
                        <?php endif; ?>

                        <button type="button"
                                class="pdp-icon-btn"
                                data-wishlist-toggle data-active="<?= $wishlisted ? 'true' : 'false' ?>"
                                data-product-id="<?= (int) $product['id'] ?>"
                                aria-pressed="<?= $wishlisted ? 'true' : 'false' ?>"
                                aria-label="<?= $wishlisted ? 'Remove from' : 'Add to' ?> wishlist: <?= e($product['name']) ?>">
                            <?= $pdpIcon('heart', 'h-5 w-5 wl-icon') ?>
                        </button>

                        <!-- Instant WhatsApp order (number stays private). -->
                        <a href="<?= e($waProductUrl) ?>" target="_blank" rel="noopener noreferrer" data-wa-link
                           aria-label="Order or inquire via WhatsApp"
                           class="pdp-wa-btn">
                            <?= $waIcon ?>
                        </a>
                    </div>

                    <div class="pdp-paynote">
                        <span class="flex min-w-0 items-center gap-1.5">
                            <?= $pdpIcon('shield', 'h-3.5 w-3.5 shrink-0 text-electric-600') ?>
                            <span>Bank transfer only · No COD · Confirmed on WhatsApp</span>
                        </span>
                        <button type="button" class="pdp-compare-btn" data-compare-toggle
                                data-product-id="<?= (int) $product['id'] ?>" aria-pressed="<?= $isCompared ? 'true' : 'false' ?>">
                            <?= $pdpIcon('compare', 'h-3.5 w-3.5') ?>
                            <span data-compare-label><?= $isCompared ? 'Compared' : 'Compare' ?></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================== Trust strip =========================== -->
        <section class="pdp-trust" aria-label="Why buy from Lala Mobiles">
            <ul class="pdp-trust-grid">
                <?php foreach ($pdpTrust as $t): ?>
                <li class="pdp-trust-item">
                    <span class="pdp-trust-ico <?= e($t['cls']) ?>"><?= $pdpIcon($t['icon'], 'h-4.5 w-4.5') ?></span>
                    <span class="min-w-0">
                        <strong><?= e($t['title']) ?></strong>
                        <small><?= e($t['detail']) ?></small>
                    </span>
                </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>

    <?php if ($showTabs): ?>
    <!-- Sticky section tabs (scroll-spy via ui.js) -->
    <nav class="pdp-tabs" aria-label="Product sections">
        <div class="shell">
            <div class="pdp-tabs-inner no-scrollbar" data-pdp-tabs>
                <?php foreach ($pdpTabs as $i => $tab): ?>
                <a href="#<?= e($tab['id']) ?>" class="pdp-tab<?= $i === 0 ? ' is-active' : '' ?>" data-pdp-tab><?= e($tab['label']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </nav>
    <?php endif; ?>

    <div class="shell">
        <?php if ($hasOverview): ?>
        <!-- ============================ Highlights ============================ -->
        <section id="pdp-overview" class="pdp-section" aria-labelledby="desc-heading">
            <div class="pdp-section-head">
                <span class="pdp-kicker">Overview</span>
                <h2 id="desc-heading" class="pdp-section-title">Highlights</h2>
            </div>
            <div class="pdp-card pdp-overview">
                <?php if (!empty($product['short_desc'])): ?>
                <p class="pdp-lead"><?= e($product['short_desc']) ?></p>
                <?php endif; ?>
                <?php if (!empty($product['description'])): ?>
                <div class="prose-body pdp-prose"><?= $product['description'] /* sanitized by sanitizeRichHtml() on save */ ?></div>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($hasSpecsSection): ?>
        <!-- ========================== Specifications ======================== -->
        <section id="pdp-specs" class="pdp-section" aria-labelledby="specs-heading">
            <div class="pdp-section-head">
                <span class="pdp-kicker">Tech Specs</span>
                <h2 id="specs-heading" class="pdp-section-title">Specifications</h2>
            </div>

            <?php if ($showKeySpecs): ?>
            <ul class="pdp-keyspecs">
                <?php foreach ($keySpecs as $ks): ?>
                <li class="pdp-keyspec">
                    <span class="pdp-keyspec-ico"><?= $pdpIcon($ks['key'], 'h-5 w-5') ?></span>
                    <span class="min-w-0">
                        <strong class="pdp-keyspec-val" title="<?= e($ks['value']) ?>"><?= e($ks['value']) ?></strong>
                        <span class="pdp-keyspec-lbl"><?= e($ks['label']) ?></span>
                    </span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <?php if ($specGroups !== []): ?>
            <div class="pdp-specgrid">
                <?php foreach ($specGroups as $group => $rows): ?>
                <div class="pdp-speccard">
                    <h3><?= e($group) ?></h3>
                    <dl>
                        <?php foreach ($rows as $spec): ?>
                        <div class="pdp-specrow" data-spec-row>
                            <dt><?= e($spec['spec_label']) ?></dt>
                            <dd><?= e($spec['spec_value']) ?></dd>
                        </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="pdp-more" data-spec-more-btn hidden>
                Show more specifications
                <?= $pdpIcon('chev-down', 'h-4 w-4') ?>
            </button>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <!-- ============================= Reviews =========================== -->
        <section id="pdp-reviews" class="pdp-section" aria-labelledby="reviews-heading">
            <div class="pdp-section-head">
                <span class="pdp-kicker">Customer Feedback</span>
                <h2 id="reviews-heading" class="pdp-section-title">Customer Reviews</h2>
            </div>

            <?php if ($reviews === []): ?>
            <div class="pdp-card pdp-empty">
                <span class="pdp-empty-ico"><?= $pdpIcon('star', 'h-5 w-5') ?></span>
                <div class="min-w-0">
                    <p class="pdp-empty-title">No reviews yet</p>
                    <p class="pdp-empty-text">Reviews appear here once a verified buyer submits one. We never publish fake ratings.</p>
                </div>
            </div>
            <?php else: ?>
                <?php if ($hasRatings): ?>
                <div class="pdp-card pdp-reviews-card">
                    <div>
                        <div class="pdp-rating-big"><?= number_format($ratingAvg, 1) ?> <small>/ 5</small></div>
                        <div class="mt-1.5">
                            <?php
                            $showCount = false;
                            $sizeClass = 'h-4 w-4';
                            include BASE_PATH . '/app/views/partials/stars.php';
                            ?>
                        </div>
                        <p class="mt-1.5 text-[12px] text-ink-muted">Based on <?= number_format(max($ratingCount, $reviewTotal)) ?> customer reviews</p>
                    </div>
                    <div class="pdp-rating-bars" role="img" aria-label="Rating breakdown">
                        <?php for ($star = 5; $star >= 1; $star--):
                            $cnt = $ratingCounts[$star] ?? 0;
                            $pct = $reviewTotal > 0 ? (int) round(($cnt / $reviewTotal) * 100) : 0;
                        ?>
                        <div class="pdp-rating-bar">
                            <span class="font-bold text-ink"><?= $star ?> ★</span>
                            <span class="pdp-rating-track"><span class="pdp-rating-fill" style="width:<?= $pct ?>%"></span></span>
                            <span class="text-right"><?= $cnt ?></span>
                        </div>
                        <?php endfor; ?>
                    </div>
                </div>
                <?php endif; ?>

                <ul class="pdp-review-grid">
                    <?php foreach ($reviews as $r):
                        $rRating = max(1, min(5, (int) $r['rating']));
                        $rWords = preg_split('/\s+/', trim((string) $r['author'])) ?: [];
                        $rInitials = '';
                        foreach ($rWords as $rw) {
                            if ($rw === '') continue;
                            $rInitials .= strtoupper(substr($rw, 0, 1));
                            if (strlen($rInitials) >= 2) break;
                        }
                        if ($rInitials === '') $rInitials = '?';
                        $rDate = !empty($r['created_at']) ? date('M j, Y', strtotime((string) $r['created_at'])) : '';
                    ?>
                    <li class="pdp-card pdp-review">
                        <div class="pdp-review-head">
                            <span class="pdp-avatar" aria-hidden="true"><?= e($rInitials) ?></span>
                            <div class="min-w-0 flex-1">
                                <p class="pdp-review-author"><?= e($r['author']) ?></p>
                                <?php if ($rDate !== ''): ?><p class="pdp-review-date"><?= e($rDate) ?></p><?php endif; ?>
                            </div>
                            <?php if (!empty($r['verified_purchase'])): ?>
                            <span class="pdp-verified"><?= $pdpIcon('check', 'h-3 w-3') ?> Verified</span>
                            <?php endif; ?>
                        </div>
                        <div class="pdp-review-stars" role="img" aria-label="Rated <?= $rRating ?> out of 5">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                            <svg viewBox="0 0 24 24" class="h-3.5 w-3.5 <?= $i <= $rRating ? 'text-gold-500' : 'text-line' ?>"
                                 fill="<?= $i <= $rRating ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path d="m12 3 2.6 5.6 6 .8-4.4 4.2 1.1 6L12 16.8 6.7 19.6l1.1-6L3.4 9.4l6-.8L12 3Z"/>
                            </svg>
                            <?php endfor; ?>
                        </div>
                        <?php if (!empty($r['title'])): ?>
                        <h3 class="pdp-review-title"><?= e($r['title']) ?></h3>
                        <?php endif; ?>
                        <?php if (!empty($r['body'])): ?>
                        <p class="pdp-review-body"><?= e($r['body']) ?></p>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <!-- ======================= Related + recent ======================== -->
        <?php if ($related !== []): ?>
        <section id="pdp-related" class="pdp-section" aria-labelledby="related-heading">
            <div class="pdp-section-head">
                <span class="pdp-kicker">You may also like</span>
                <h2 id="related-heading" class="pdp-section-title">Related Products</h2>
            </div>
            <?= \App\Core\View::partial('partials/product-row', ['products' => $related, 'ctx' => 'related', 'carousel' => false]) ?>
        </section>
        <?php endif; ?>

        <?php if ($recent !== []): ?>
        <section id="pdp-recent" class="pdp-section" aria-labelledby="recent-heading">
            <div class="pdp-section-head">
                <span class="pdp-kicker">Keep browsing</span>
                <h2 id="recent-heading" class="pdp-section-title">Recently Viewed</h2>
            </div>
            <?= \App\Core\View::partial('partials/product-row', ['products' => $recent, 'ctx' => 'recent', 'carousel' => true]) ?>
        </section>
        <?php endif; ?>
    </div>
</article>

<?php $specsAnchor = $hasSpecsSection ? '#pdp-specs' : ($hasOverview ? '#pdp-overview' : '#pdp-reviews'); ?>
<!-- Mobile quick bar: appears once the main Add to Cart row scrolls away -->
<div class="pdp-mobilebar md:hidden" data-sticky-buy hidden>
    <div class="pdp-mobilebar-inner">
        <a href="<?= e($specsAnchor) ?>" class="pdp-mobilebar-item">
            <?= $pdpIcon('specs', 'h-5 w-5') ?>
            <span><?= $hasSpecsSection ? 'Specs' : 'Details' ?></span>
        </a>
        <a href="#pdp-reviews" class="pdp-mobilebar-item">
            <?= $pdpIcon('review', 'h-5 w-5') ?>
            <span>Reviews</span>
        </a>
        <button type="button" class="pdp-mobilebar-item" data-compare-toggle
                data-product-id="<?= (int) $product['id'] ?>" aria-pressed="<?= $isCompared ? 'true' : 'false' ?>">
            <?= $pdpIcon('compare', 'h-5 w-5') ?>
            <span data-compare-label><?= $isCompared ? 'Compared' : 'Compare' ?></span>
        </button>
        <a href="<?= e($waProductUrl) ?>" target="_blank" rel="noopener noreferrer" data-wa-link
           class="pdp-mobilebar-wa" aria-label="Order or inquire via WhatsApp">
            <?= $waIcon ?>
        </a>
        <button type="button" class="pdp-mobilebar-cart" data-sticky-buy-submit data-variant-add<?= $isOut ? ' disabled' : '' ?>>
            <?= $pdpIcon('cart', 'h-4 w-4') ?>
            <span><?= $isOut && $variants === [] ? 'Out of stock' : 'Add to Cart' ?></span>
        </button>
    </div>
</div>

<div id="gallery-lightbox" class="fixed inset-0 z-[95] hidden items-center justify-center bg-slate-950/90 p-4" role="dialog" aria-modal="true" aria-label="Product image preview" data-gallery-lightbox>
    <button type="button" class="absolute right-4 top-4 grid h-11 w-11 place-items-center rounded-full bg-white/10 text-white hover:bg-white/20" data-gallery-lightbox-close aria-label="Close image preview"><?= $pdpIcon('close', 'h-6 w-6') ?></button>
    <img src="<?= e($gallery[0]['path']) ?>" alt="<?= e(($gallery[0]['alt'] ?? '') !== '' ? $gallery[0]['alt'] : $product['name']) ?>" width="1200" height="1200" loading="lazy" decoding="async" class="max-h-[88vh] max-w-full rounded-xl object-contain" data-gallery-lightbox-image>
</div>

<?php if ($variantMatrix !== []): ?>
<script type="application/json" id="pdp-variant-data"><?= json_encode($variantMatrix, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
