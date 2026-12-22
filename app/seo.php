<?php
declare(strict_types=1);

function get_faqs(): array
{
    return [
        [
            'q' => 'How long does new plaster take to dry before I can paint?',
            'a' => 'A fresh skim coat over plasterboard or previously painted walls normally turns from dark pink to uniform light matte pink within 5 to 7 days in a well-ventilated room. Always apply a diluted mist coat (roughly 70% matte emulsion to 30% clean water) before your final coats so the paint bonds cleanly.',
        ],
        [
            'q' => 'Can you cover old Artex or textured ceilings?',
            'a' => 'Yes — overboarding or bonding and skimming over Artex is one of our most popular jobs in Thelwall and Warrington. It gives you a crisp, modern, glass-smooth ceiling without messy stripping.',
        ],
        [
            'q' => 'How tidy is the work and do you protect floors and stairs?',
            'a' => 'We pride ourselves on leaving every home clean and tidy. Carpets, wood floors, stairs, handrails, kitchen units, and door frames are fully covered with dust sheets and protective tape before mixing begins, and we clean up thoroughly at the end of each day.',
        ],
        [
            'q' => 'How does booking a quote work?',
            'a' => 'Just fill in the short booking form on this page with your postcode, what needs doing, and a preferred visit date — or ring John directly on 07832 109650. You can even attach a couple of photos from your phone. John will pop round, inspect the walls or ceilings, and send a clear, no-obligation written quote.',
        ],
        [
            'q' => 'Which areas around Thelwall do you cover?',
            'a' => 'Based right in Thelwall (WA4), we cover Grappenhall, Latchford, Stockton Heath, Appleton, Walton, Lymm, Woolston, Birchwood, Padgate, Great Sankey, wider Warrington, Knutsford, and Altrincham.',
        ],
        [
            'q' => 'How do I pay once the work is finished?',
            'a' => 'Once your plastering is complete and you are delighted with the finish, John sends a clear itemised invoice straight to your email with bank transfer details (cash is also accepted).',
        ],
    ];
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
