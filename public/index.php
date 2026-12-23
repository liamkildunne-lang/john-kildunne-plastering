<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$s = all_settings();
$site = get_site_content();
$biz = $s['business_name'] ?? 'John Kildunne Plastering';
$phone = $s['phone'] ?? '07832 109650';
$phoneHref = 'tel:' . clean_phone($phone);
$email = $s['email'] ?? 'Johnkildunne@gmail.com';
$waHref = whatsapp_url($phone, 'Hi John, I would like to ask about a plastering quote please.');
$gbpUrl = $s['google_business_url'] ?? 'https://share.google/jldKAGl9YMtVJDNqP';
$rating = number_format((float)($s['google_rating'] ?? 5.0), 1);
$areas = array_values(array_filter(array_map('trim', explode(',', $s['areas_served'] ?? ''))));
$photos = q('SELECT * FROM photos WHERE is_visible = 1 ORDER BY sort_order DESC, id DESC')->fetchAll();
$reviews = q('SELECT * FROM reviews WHERE is_visible = 1 ORDER BY sort_order DESC, id DESC')->fetchAll();
$faqs = get_faqs();

$hero = $site['hero'];
$about = $site['about'];
$headings = $site['headings'];
$services = $site['services'];
$sections = $site['sections'];

$heroPhoto = !empty($photos[0]) ? photo_url($photos[0], false) : '/assets/gallery/skim-living-room.jpg';
$catLabels = [
    'skimming'    => 'Skimming',
    'ceilings'    => 'Ceilings',
    'rendering'   => 'Rendering',
    'renovations' => 'Renovations',
    'repairs'     => 'Repairs',
];

$navLabels = [
    'services' => 'Services',
    'about'    => 'About',
    'work'     => 'Our Work',
    'reviews'  => 'Reviews',
    'areas'    => 'Areas',
    'faq'      => 'FAQ',
];
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?= render_seo_head($s) ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/site.css?v=5">
</head>
<body>

<div class="topbar">
    <div class="container topbar-inner">
        <div class="topbar-meta">
            <span>Based in <?= h($s['locality'] ?? 'Thelwall') ?>, <?= h($s['town'] ?? 'Warrington') ?> (<?= h($s['postcode'] ?? 'WA4 2JA') ?>)</span>
            <span>Over <?= h($s['years_experience'] ?? '35+') ?> years in the trade</span>
        </div>
        <div class="topbar-meta">
            <a href="mailto:<?= h($email) ?>"><?= h($email) ?></a>
            <a href="<?= h($phoneHref) ?>">Call <?= h($phone) ?></a>
        </div>
    </div>
</div>

<?php if (!empty($site['announcement_enabled']) && trim((string)$site['announcement_text']) !== ''): ?>
<div class="site-announcement" role="status">
    <div class="container"><?= h($site['announcement_text']) ?></div>
</div>
<?php endif; ?>

<header class="site-header">
    <div class="container header-inner">
        <a href="#top" class="brand" aria-label="<?= h($biz) ?> Home">
            <img src="/assets/logo-sm.png" width="52" height="52" alt="<?= h($biz) ?> logo">
            <div class="brand-text">
                <strong>John Kildunne</strong>
                <span>Plastering &bull; Thelwall</span>
            </div>
        </a>

        <nav class="nav-links" id="nav-links" aria-label="Primary navigation">
            <?php foreach ($sections as $sec):
                if (empty($sec['visible']) || !isset($navLabels[$sec['id']])) continue;
            ?>
                <a href="#<?= h($sec['id']) ?>"><?= h($navLabels[$sec['id']]) ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="header-actions">
            <a href="<?= h($phoneHref) ?>" class="btn btn-outline btn-sm call-btn"><?= h($phone) ?></a>
            <a href="#book-quote" class="btn btn-primary btn-sm">Book Free Quote</a>
            <button type="button" class="nav-toggle" id="nav-toggle" aria-expanded="false" aria-controls="nav-links" aria-label="Toggle menu">&#9776;</button>
        </div>
    </div>
</header>

<main id="top">
    <!-- Hero -->
    <section class="hero">
        <div class="container hero-inner">
            <div>
                <span class="hero-eyebrow"><?= h($hero['eyebrow']) ?></span>
                <h1><?= h($hero['headline']) ?></h1>
                <p class="hero-lead"><?= h($hero['lead']) ?></p>
                <div class="hero-ctas">
                    <a href="#book-quote" class="btn btn-primary btn-lg"><?= h($hero['cta_primary']) ?></a>
                    <?php if (!empty($hero['show_call_btn'])): ?>
                        <a href="<?= h($phoneHref) ?>" class="btn btn-outline-light btn-lg">Call <?= h($phone) ?></a>
                    <?php endif; ?>
                </div>
                <a href="<?= h($gbpUrl) ?>" target="_blank" rel="noopener noreferrer" class="hero-rating-link">
                    <span class="stars" aria-hidden="true">&#9733;&#9733;&#9733;&#9733;&#9733;</span>
                    <span><strong><?= h($rating) ?></strong> on Google &bull; View profile &amp; reviews &rarr;</span>
                </a>
            </div>
            <div class="hero-visual">
                <div class="hero-photo-frame">
                    <img src="<?= h($heroPhoto) ?>" width="640" height="480" alt="Freshly skimmed glass-smooth plaster living room by John Kildunne Plastering" fetchpriority="high">
                </div>
                <div class="hero-crest">
                    <img src="/assets/logo.png" width="114" height="114" alt="<?= h($biz) ?> emblem">
                </div>
            </div>
        </div>
    </section>

    <?php foreach ($sections as $sec):
        if (empty($sec['visible'])) continue;
        $sid = $sec['id'];

        if ($sid === 'trust'): ?>
    <!-- Trust strip -->
    <div class="trust-bar" id="trust">
        <div class="container trust-grid">
            <div class="trust-item">
                <div class="trust-icon" aria-hidden="true"><?= h($s['years_experience'] ?? '35+') ?></div>
                <div><strong>Years Experience</strong><span>Time-served Cheshire &amp; Warrington craftsman</span></div>
            </div>
            <div class="trust-item">
                <div class="trust-icon" aria-hidden="true">&#10003;</div>
                <div><strong>Glass-Smooth Finish</strong><span>Crisp edges &amp; walls ready for decorating</span></div>
            </div>
            <div class="trust-item">
                <div class="trust-icon" aria-hidden="true">&#9733;</div>
                <div><strong>Clean &amp; Reliable</strong><span>Dust sheets taped down &amp; tidy every day</span></div>
            </div>
            <div class="trust-item">
                <div class="trust-icon" aria-hidden="true">&pound;</div>
                <div><strong>Free Written Quotes</strong><span>Clear pricing with no hidden surprises</span></div>
            </div>
        </div>
    </div>

        <?php elseif ($sid === 'services'): ?>
    <!-- Services -->
    <section class="section" id="services">
        <div class="container">
            <div class="section-head">
                <span class="kicker"><?= h($headings['services']['kicker']) ?></span>
                <h2><?= h($headings['services']['heading']) ?></h2>
                <p><?= h($headings['services']['intro']) ?></p>
            </div>
            <div class="services-grid">
                <?php foreach ($services as $idx => $sv): ?>
                <article class="service-card">
                    <div>
                        <span class="service-num"><?= sprintf('%02d', $idx + 1) ?></span>
                        <h3><?= h($sv['title']) ?></h3>
                        <p><?= h($sv['description']) ?></p>
                    </div>
                    <a href="#book-quote" class="service-link" data-service="<?= h($sv['service_value'] ?? $sv['title']) ?>">Request a quote &rarr;</a>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

        <?php elseif ($sid === 'about'): ?>
    <!-- About -->
    <section class="section section-alt" id="about">
        <div class="container about-grid">
            <div class="about-badge-panel">
                <img src="/assets/logo.png" width="210" height="210" alt="<?= h($biz) ?> crest" loading="lazy">
                <h3><?= h($about['badge_title']) ?></h3>
                <p><?= h($about['badge_text']) ?></p>
            </div>
            <div>
                <span class="kicker"><?= h($about['kicker']) ?></span>
                <h2><?= h($about['heading']) ?></h2>
                <p><?= h($about['para1']) ?></p>
                <?php if (!empty($about['para2'])): ?>
                    <p><?= h($about['para2']) ?></p>
                <?php endif; ?>
                <?php if (!empty($about['highlights'])): ?>
                <ul class="about-highlights">
                    <?php foreach ($about['highlights'] as $hl): ?>
                        <li><span class="check-dot" aria-hidden="true">&#10003;</span><?= h($hl) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
                <a href="#book-quote" class="btn btn-green">Arrange a Free Quote Visit</a>
            </div>
        </div>
    </section>

        <?php elseif ($sid === 'work'): ?>
    <!-- Curated Gallery -->
    <section class="section" id="work">
        <div class="container">
            <div class="section-head">
                <span class="kicker"><?= h($headings['work']['kicker']) ?></span>
                <h2><?= h($headings['work']['heading']) ?></h2>
                <p><?= h($headings['work']['intro']) ?></p>
            </div>

            <?php if (!empty($photos)):
                $hasBeforeAfter = false;
                foreach ($photos as $p) {
                    if (!empty($p['before_filename'])) { $hasBeforeAfter = true; break; }
                }
            ?>
                <div class="gallery-filters" role="group" aria-label="Filter gallery by type of work">
                    <button type="button" class="filter-btn active" data-filter="all">All Work</button>
                    <?php if ($hasBeforeAfter): ?>
                        <button type="button" class="filter-btn" data-filter="before-after">Before &amp; After</button>
                    <?php endif; ?>
                    <button type="button" class="filter-btn" data-filter="skimming">Skimming</button>
                    <button type="button" class="filter-btn" data-filter="ceilings">Ceilings</button>
                    <button type="button" class="filter-btn" data-filter="rendering">Rendering</button>
                    <button type="button" class="filter-btn" data-filter="renovations">Renovations</button>
                </div>

                <div class="gallery-grid <?= count($photos) > 4 ? 'has-many' : '' ?>" id="gallery-grid">
                    <?php foreach ($photos as $p):
                        $fullUrl = photo_url($p, false);
                        $thumbUrl = photo_url($p, true);
                        $beforeFull = photo_before_url($p, false);
                        $beforeThumb = photo_before_url($p, true);
                        $isBA = ($beforeFull !== '');
                        $cat = (string)($p['category'] ?? 'skimming');
                        $cap = (string)($p['caption'] ?? 'John Kildunne Plastering');
                    ?>
                        <?php if ($isBA): ?>
                            <figure class="gallery-card gallery-card-ba" data-category="<?= h($cat) ?>" data-ba="1" data-full="<?= h($fullUrl) ?>" data-before-full="<?= h($beforeFull) ?>" data-caption="<?= h($cap) ?>">
                                <div class="gallery-card-img">
                                    <div class="ba-compare" style="--pos:50%">
                                        <img class="ba-after-img" src="<?= h($thumbUrl) ?>" width="680" height="510" alt="After: <?= h($cap) ?>" loading="lazy" draggable="false">
                                        <div class="ba-before-wrap">
                                            <img class="ba-before-img" src="<?= h($beforeThumb) ?>" width="680" height="510" alt="Before: <?= h($cap) ?>" loading="lazy" draggable="false">
                                        </div>
                                        <span class="ba-badge ba-badge-before">Before</span>
                                        <span class="ba-badge ba-badge-after">After</span>
                                        <div class="ba-divider" aria-hidden="true"><span class="ba-handle">&#9664;&#9654;</span></div>
                                        <input type="range" class="ba-range" min="0" max="100" value="50" aria-label="Slide to compare before and after: <?= h($cap) ?>">
                                    </div>
                                </div>
                                <figcaption>
                                    <span><?= h($cap) ?></span>
                                    <span class="ba-cap-actions">
                                        <span class="cat-tag">Before &amp; After</span>
                                        <button type="button" class="ba-expand-btn" aria-label="Expand before and after photo">Expand</button>
                                    </span>
                                </figcaption>
                            </figure>
                        <?php else: ?>
                            <figure class="gallery-card" data-category="<?= h($cat) ?>" data-full="<?= h($fullUrl) ?>" data-caption="<?= h($cap) ?>" tabindex="0" role="button" aria-label="Zoom photo: <?= h($cap) ?>">
                                <div class="gallery-card-img">
                                    <img src="<?= h($thumbUrl) ?>" width="680" height="510" alt="<?= h($cap) ?>" loading="lazy">
                                </div>
                                <figcaption>
                                    <span><?= h($cap) ?></span>
                                    <span class="cat-tag"><?= h($catLabels[$cat] ?? ucfirst($cat)) ?></span>
                                </figcaption>
                            </figure>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p>Fresh project photos are being added shortly. Check out our <a href="<?= h($gbpUrl) ?>" target="_blank" rel="noopener">Google Business profile</a> in the meantime!</p>
            <?php endif; ?>
        </div>
    </section>

        <?php elseif ($sid === 'reviews'): ?>
    <!-- Reviews -->
    <section class="section section-dark" id="reviews">
        <div class="container">
            <div class="reviews-header">
                <div class="section-head" style="margin-bottom:0">
                    <span class="kicker"><?= h($headings['reviews']['kicker']) ?></span>
                    <h2><?= h($headings['reviews']['heading']) ?></h2>
                    <p><?= h($headings['reviews']['intro']) ?></p>
                </div>
                <div class="google-summary-card">
                    <div class="google-score"><?= h($rating) ?></div>
                    <div>
                        <div class="stars" aria-label="<?= h($rating) ?> out of 5 stars">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
                        <div style="font-size:0.84rem;color:#e5dfd2">Google Business Profile</div>
                    </div>
                </div>
            </div>

            <div class="reviews-grid">
                <?php foreach ($reviews as $rv): ?>
                    <article class="review-card">
                        <div>
                            <div class="stars" aria-label="<?= (int)$rv['rating'] ?> out of 5 stars"><?= str_repeat('&#9733;', max(1, min(5, (int)$rv['rating']))) ?></div>
                            <blockquote>&ldquo;<?= h($rv['review_text']) ?>&rdquo;</blockquote>
                        </div>
                        <div class="review-author">
                            <strong><?= h($rv['author_name']) ?></strong>
                            <span><?= h($rv['relative_date'] ?: 'Verified Customer') ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="reviews-actions">
                <a href="<?= h($gbpUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary">Read All Reviews on Google</a>
                <a href="<?= h($gbpUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-light">Leave John a Review</a>
            </div>
        </div>
    </section>

        <?php elseif ($sid === 'book-quote'): ?>
    <!-- Quote Booking Section -->
    <section class="section section-alt" id="book-quote">
        <div class="container">
            <div class="section-head">
                <span class="kicker"><?= h($headings['book_quote']['kicker']) ?></span>
                <h2><?= h($headings['book_quote']['heading']) ?></h2>
                <p><?= h($headings['book_quote']['intro']) ?></p>
            </div>

            <div class="booking-layout">
                <aside class="booking-info">
                    <h3>Prefer to Chat First?</h3>
                    <p>Call or message John directly — happy to answer quick questions, talk through drying times, or fit in a quote visit around your week.</p>
                    <ul class="contact-list">
                        <li>
                            <small>Direct Mobile</small>
                            <a href="<?= h($phoneHref) ?>"><?= h($phone) ?></a>
                        </li>
                        <li>
                            <small>Email</small>
                            <a href="mailto:<?= h($email) ?>"><?= h($email) ?></a>
                        </li>
                        <li>
                            <small>WhatsApp</small>
                            <a href="<?= h($waHref) ?>" target="_blank" rel="noopener noreferrer">Message John on WhatsApp &rarr;</a>
                        </li>
                        <li>
                            <small>Base Location</small>
                            <strong><?= h($s['locality'] ?? 'Thelwall') ?>, <?= h($s['town'] ?? 'Warrington') ?>, <?= h($s['postcode'] ?? 'WA4 2JA') ?></strong>
                        </li>
                        <li>
                            <small>Hours</small>
                            <span style="color:#e5dfd2;font-size:0.94rem"><?= h($s['opening_hours'] ?? 'Mon–Fri 07:30–17:30 | Sat 08:00–13:00') ?></span>
                        </li>
                    </ul>
                    <p style="font-size:0.86rem;margin:0;color:#cfd7d1">No deposit required to book a quote visit. Once the job is done, John sends a simple email invoice with bank transfer details.</p>
                </aside>

                <div class="booking-form-card">
                    <div id="booking-alert" class="form-alert" role="alert"></div>
                    <form id="quote-form" enctype="multipart/form-data" novalidate>
                        <div class="sr-only" aria-hidden="true">
                            <label for="website_url">Leave blank</label>
                            <input type="text" id="website_url" name="website_url" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="form-grid">
                            <div class="field">
                                <label for="customer_name">Your Full Name *</label>
                                <input type="text" id="customer_name" name="customer_name" required placeholder="e.g. Sarah Thompson" autocomplete="name">
                            </div>
                            <div class="field">
                                <label for="phone">Phone Number *</label>
                                <input type="tel" id="phone" name="phone" required placeholder="e.g. 07700 900123" autocomplete="tel">
                            </div>
                            <div class="field">
                                <label for="email">Email Address *</label>
                                <input type="email" id="email" name="email" required placeholder="For your quote &amp; invoice" autocomplete="email">
                            </div>
                            <div class="field">
                                <label for="postcode">Postcode *</label>
                                <input type="text" id="postcode" name="postcode" required placeholder="e.g. WA4 2JA" autocomplete="postal-code">
                            </div>
                            <div class="field full">
                                <label for="address">Street Address / Village <span class="opt">(optional)</span></label>
                                <input type="text" id="address" name="address" placeholder="e.g. 12 Pickering Road, Thelwall" autocomplete="street-address">
                            </div>
                            <div class="field">
                                <label for="service_type">Type of Work *</label>
                                <select id="service_type" name="service_type">
                                    <?php foreach ($services as $sv): ?>
                                        <option><?= h($sv['service_value'] ?? $sv['title']) ?></option>
                                    <?php endforeach; ?>
                                    <option>Coving / Heritage Work</option>
                                    <option>Not Sure — Need Advice</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="room_scope">Rough Size / Rooms <span class="opt">(optional)</span></label>
                                <input type="text" id="room_scope" name="room_scope" placeholder="e.g. 1 bedroom ceiling, hall &amp; stairs">
                            </div>
                            <div class="field">
                                <label for="preferred_date">Preferred Quote Visit Date</label>
                                <input type="date" id="preferred_date" name="preferred_date" min="<?= date('Y-m-d') ?>">
                            </div>
                            <div class="field">
                                <label for="preferred_slot">Preferred Time</label>
                                <select id="preferred_slot" name="preferred_slot">
                                    <option>Flexible</option>
                                    <option>Morning (8am–12pm)</option>
                                    <option>Afternoon (12pm–5pm)</option>
                                    <option>Late Afternoon / Evening</option>
                                    <option>Saturday Morning</option>
                                </select>
                            </div>
                            <div class="field full">
                                <label for="description">Tell John About the Job</label>
                                <textarea id="description" name="description" placeholder="Any cracked plaster, Artex, blown areas, wallpaper stripped yet, ideal start month, etc."></textarea>
                            </div>
                            <div class="field full">
                                <label for="job_photos">Add Photos of the Wall / Ceiling <span class="opt">(optional, up to 4)</span></label>
                                <div class="upload-box">
                                    <input type="file" id="job_photos" name="photos[]" accept="image/*" multiple>
                                    <div class="upload-hint">Helps John give an accurate quote faster. JPG, PNG, or phone photos welcome.</div>
                                    <div class="photo-previews" id="photo-previews"></div>
                                </div>
                            </div>
                            <div class="field full" style="margin-top:6px">
                                <button type="submit" class="btn btn-green btn-lg" id="submit-quote-btn" style="width:100%">Request My Free Quote Visit</button>
                            </div>
                        </div>
                    </form>
                    <div id="booking-success" class="booking-success" hidden>
                        <h3>Quote Request Received!</h3>
                        <p>Thanks — John has been notified and a confirmation email is on its way to you.</p>
                        <div class="ref-pill" id="booking-ref">JKP-1001</div>
                        <p>If it's urgent, give John a ring directly on <a href="<?= h($phoneHref) ?>"><strong><?= h($phone) ?></strong></a>.</p>
                        <button type="button" class="btn btn-outline" id="new-booking-btn">Book Another Quote</button>
                    </div>
                </div>
            </div>
        </div>
    </section>

        <?php elseif ($sid === 'areas'): ?>
    <!-- Local SEO Areas -->
    <section class="section" id="areas">
        <div class="container">
            <div class="section-head center">
                <span class="kicker"><?= h($headings['areas']['kicker']) ?></span>
                <h2><?= h($headings['areas']['heading']) ?></h2>
                <p><?= h($headings['areas']['intro']) ?></p>
            </div>
            <div class="areas-cloud" style="justify-content:center">
                <?php foreach ($areas as $idx => $area): ?>
                    <span class="area-tag <?= $idx === 0 ? 'primary' : '' ?>"><?= h($area) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

        <?php elseif ($sid === 'faq'): ?>
    <!-- FAQ -->
    <section class="section section-alt" id="faq">
        <div class="container">
            <div class="section-head center">
                <span class="kicker"><?= h($headings['faq']['kicker']) ?></span>
                <h2><?= h($headings['faq']['heading']) ?></h2>
                <p><?= h($headings['faq']['intro']) ?></p>
            </div>
            <div class="faq-list">
                <?php foreach ($faqs as $f): ?>
                    <details class="faq-item">
                        <summary><?= h($f['q']) ?></summary>
                        <p><?= h($f['a']) ?></p>
                    </details>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
        <?php endif; ?>
    <?php endforeach; ?>
</main>

<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div>
                <div class="footer-brand">
                    <img src="/assets/logo-sm.png" width="58" height="58" alt="<?= h($biz) ?>">
                    <div>
                        <strong><?= h($biz) ?></strong>
                        <span style="color:#e5ad36;font-size:0.84rem">Over <?= h($s['years_experience'] ?? '35+') ?> Years Experience</span>
                    </div>
                </div>
                <p style="color:#cfd7d1;font-size:0.93rem;max-width:42ch">Traditional plastering, glass-smooth skimming, Artex ceiling overboarding, plasterboarding, and external rendering in Thelwall, Warrington &amp; Cheshire.</p>
            </div>
            <div>
                <h4>Quick Links</h4>
                <ul>
                    <?php foreach ($sections as $sec):
                        if (empty($sec['visible']) || !isset($navLabels[$sec['id']])) continue;
                    ?>
                        <li><a href="#<?= h($sec['id']) ?>"><?= h($navLabels[$sec['id']]) ?></a></li>
                    <?php endforeach; ?>
                    <li><a href="#book-quote">Book a Free Quote</a></li>
                </ul>
            </div>
            <div>
                <h4>Contact John</h4>
                <ul>
                    <li><a href="<?= h($phoneHref) ?>"><?= h($phone) ?></a></li>
                    <li><a href="mailto:<?= h($email) ?>"><?= h($email) ?></a></li>
                    <li><a href="<?= h($gbpUrl) ?>" target="_blank" rel="noopener noreferrer">Google Business Profile</a></li>
                    <li style="color:#cfd7d1;font-size:0.9rem"><?= h($s['street_address'] ?? '34 Alderley Rd') ?>, <?= h($s['locality'] ?? 'Thelwall') ?>, <?= h($s['postcode'] ?? 'WA4 2JA') ?></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; <?= date('Y') ?> <?= h($biz) ?>. All rights reserved.</span>
            <span><a href="/admin/" style="color:#9fada4">Admin Login</a></span>
        </div>
    </div>
</footer>

<!-- Sticky mobile action bar -->
<div class="mobile-bar" role="region" aria-label="Quick contact actions">
    <a href="<?= h($phoneHref) ?>" class="btn btn-outline-light">Call John</a>
    <a href="#book-quote" class="btn btn-primary">Free Quote</a>
</div>

<!-- Lightbox -->
<div class="lightbox" id="lightbox" role="dialog" aria-modal="true" aria-label="Expanded project photo">
    <button type="button" class="lightbox-close" id="lightbox-close" aria-label="Close photo">&times;</button>
    <div class="lightbox-inner">
        <img id="lightbox-img" src="" alt="">
        <div id="lightbox-ba" class="ba-compare ba-compare-lg" style="--pos:50%" hidden>
            <img id="lb-after-img" class="ba-after-img" src="" alt="" draggable="false">
            <div class="ba-before-wrap">
                <img id="lb-before-img" class="ba-before-img" src="" alt="" draggable="false">
            </div>
            <span class="ba-badge ba-badge-before">Before</span>
            <span class="ba-badge ba-badge-after">After</span>
            <div class="ba-divider" aria-hidden="true"><span class="ba-handle">&#9664;&#9654;</span></div>
            <input type="range" class="ba-range" id="lb-ba-range" min="0" max="100" value="50" aria-label="Compare before and after full screen">
        </div>
        <div class="lightbox-caption" id="lightbox-caption"></div>
    </div>
</div>

<script src="/assets/js/site.js?v=2" defer></script>
</body>
</html>
