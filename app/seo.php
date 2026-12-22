<?php
declare(strict_types=1);

function get_faqs(): array
{
    if (function_exists('get_site_content')) {
        $sc = get_site_content();
        if (!empty($sc['faqs']) && is_array($sc['faqs'])) {
            $clean = [];
            foreach ($sc['faqs'] as $f) {
                $q = trim((string)($f['q'] ?? ''));
                $a = trim((string)($f['a'] ?? ''));
                if ($q !== '' && $a !== '') {
                    $clean[] = ['q' => $q, 'a' => $a];
                }
            }
            if (!empty($clean)) {
                return $clean;
            }
        }
    }
    return default_faqs();
}

function render_seo_head(array $s): string
{
    $biz = $s['business_name'] ?? 'John Kildunne Plastering';
    $phone = $s['phone'] ?? '07832 109650';
    $url = base_url() . '/';
    $title = 'John Kildunne Plastering | Plasterer in Thelwall, Warrington & Cheshire';
    $desc = 'Trusted local plasterer in Thelwall, Warrington with over 35 years experience. Glass-smooth skimming, Artex ceiling cover, plasterboarding & external rendering across WA4, Lymm, Stockton Heath & Cheshire. Free quotes — call ' . $phone . '.';
    $ogImg = base_url() . '/assets/og-card.jpg';
    $gsc = trim($s['gsc_verification'] ?? '');
    $ga = trim($s['ga_measurement_id'] ?? '');

    $areas = array_values(array_filter(array_map('trim', explode(',', $s['areas_served'] ?? ''))));
    $ratingVal = (float)($s['google_rating'] ?? 5.0);
    $ratingCnt = max(1, (int)($s['google_review_count'] ?? 1));

    $businessSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'HomeAndConstructionBusiness',
        '@id' => $url . '#business',
        'name' => $biz,
        'description' => $desc,
        'url' => $url,
        'image' => $ogImg,
        'logo' => base_url() . '/assets/logo.png',
        'telephone' => $s['phone_e164'] ?? '+447832109650',
        'email' => $s['email'] ?? 'Johnkildunne@gmail.com',
        'priceRange' => '££',
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => $s['street_address'] ?? '34 Alderley Rd',
            'addressLocality' => $s['locality'] ?? 'Thelwall',
            'addressRegion' => $s['county'] ?? 'Cheshire',
            'postalCode' => $s['postcode'] ?? 'WA4 2JA',
            'addressCountry' => 'GB',
        ],
        'geo' => [
            '@type' => 'GeoCoordinates',
            'latitude' => 53.3842138,
            'longitude' => -2.5297732,
        ],
        'areaServed' => array_map(fn($a) => ['@type' => 'City', 'name' => $a], $areas),
        'sameAs' => array_values(array_filter([$s['google_business_url'] ?? ''])),
        'openingHoursSpecification' => [
            [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
                'opens' => '07:30',
                'closes' => '17:30',
            ],
            [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Saturday'],
                'opens' => '08:00',
                'closes' => '13:00',
            ],
        ],
        'aggregateRating' => [
            '@type' => 'AggregateRating',
            'ratingValue' => number_format($ratingVal, 1),
            'bestRating' => '5',
            'reviewCount' => $ratingCnt,
        ],
        'hasOfferCatalog' => [
            '@type' => 'OfferCatalog',
            'name' => 'Plastering & Rendering Services',
            'itemListElement' => [
                ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Internal Skimming & Re-Skimming']],
                ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Artex Ceiling Overboarding & Smoothing']],
                ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Plasterboarding & Dry Lining']],
                ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'External Rendering (Sand & Cement, Silicone, Monocouche)']],
                ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Patch Repairs & Full House Renovations']],
                ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Coving & Heritage Plasterwork']],
            ],
        ],
    ];

    $faqSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn($f) => [
            '@type' => 'Question',
            'name' => $f['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
        ], get_faqs()),
    ];

    $out = [];
    $out[] = '<title>' . h($title) . '</title>';
    $out[] = '<meta name="description" content="' . h($desc) . '">';
    $out[] = '<link rel="canonical" href="' . h($url) . '">';
    $out[] = '<meta name="geo.region" content="GB-WRT">';
    $out[] = '<meta name="geo.placename" content="Thelwall, Warrington">';
    $out[] = '<meta name="geo.position" content="53.3842;-2.5298">';
    $out[] = '<meta name="ICBM" content="53.3842, -2.5298">';
    $out[] = '<meta name="robots" content="index, follow, max-image-preview:large">';
    if ($gsc !== '') {
        $out[] = '<meta name="google-site-verification" content="' . h($gsc) . '">';
    }
    $out[] = '<meta property="og:type" content="website">';
    $out[] = '<meta property="og:locale" content="en_GB">';
    $out[] = '<meta property="og:site_name" content="' . h($biz) . '">';
    $out[] = '<meta property="og:title" content="' . h($title) . '">';
    $out[] = '<meta property="og:description" content="' . h($desc) . '">';
    $out[] = '<meta property="og:url" content="' . h($url) . '">';
    $out[] = '<meta property="og:image" content="' . h($ogImg) . '">';
    $out[] = '<meta property="og:image:width" content="1200">';
    $out[] = '<meta property="og:image:height" content="630">';
    $out[] = '<meta name="twitter:card" content="summary_large_image">';
    $out[] = '<meta name="twitter:title" content="' . h($title) . '">';
    $out[] = '<meta name="twitter:description" content="' . h($desc) . '">';
    $out[] = '<meta name="twitter:image" content="' . h($ogImg) . '">';
    $out[] = '<link rel="icon" href="/favicon.ico" sizes="any">';
    $out[] = '<link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">';
    $out[] = '<meta name="theme-color" content="#04321b">';
    $out[] = '<script type="application/ld+json">' . json_encode($businessSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>';
    $out[] = '<script type="application/ld+json">' . json_encode($faqSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>';
    if ($ga !== '' && preg_match('/^G-[A-Z0-9]+$/', $ga)) {
        $out[] = '<script async src="https://www.googletagmanager.com/gtag/js?id=' . h($ga) . '"></script>';
        $out[] = '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","' . h($ga) . '");</script>';
    }
    return implode("\n    ", $out);
}
