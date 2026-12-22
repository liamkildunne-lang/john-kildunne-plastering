<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$s = all_settings();
$biz = $s['business_name'] ?? 'John Kildunne Plastering';
$phone = $s['phone'] ?? '07832 109650';
$phoneHref = 'tel:' . clean_phone($phone);
$email = $s['email'] ?? 'Johnkildunne@gmail.com';
$waHref = whatsapp_url($phone, 'Hi John, I would like to ask about a plastering quote please.');
$gbpUrl = $s['google_business_url'] ?? 'https://share.google/jldKAGl9YMtVJDNqP';
$rating = number_format((float)($s['google_rating'] ?? 5.0), 1);
$reviewCount = (int)($s['google_review_count'] ?? 24);
$areas = array_values(array_filter(array_map('trim', explode(',', $s['areas_served'] ?? ''))));
$photos = q('SELECT * FROM photos WHERE is_visible = 1 ORDER BY sort_order DESC, id DESC')->fetchAll();
$reviews = q('SELECT * FROM reviews WHERE is_visible = 1 ORDER BY sort_order DESC, id DESC')->fetchAll();
$faqs = get_faqs();

$heroPhoto = !empty($photos[0]) ? photo_url($photos[0], false) : '/assets/gallery/skim-living-room.jpg';
$catLabels = [
    'skimming' => 'Skimming',
    'ceilings' => 'Ceilings',
    'rendering' => 'Rendering',
    'renovations' => 'Renovations',
    'repairs' => 'Repairs',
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
    <link rel="stylesheet" href="/assets/css/site.css?v=2">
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
            <a href="#services">Services</a>
            <a href="#about">About</a>
            <a href="#work">Our Work</a>
            <a href="#reviews">Reviews</a>
            <a href="#areas">Areas</a>
            <a href="#faq">FAQ</a>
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
                <span class="hero-eyebrow">Thelwall &bull; Warrington &bull; Cheshire</span>
                <h1>Glass-Smooth Plastering &amp; Rendering Built to Last</h1>
                <p class="hero-lead">
                    With over <?= h($s['years_experience'] ?? '35+') ?> years of hands-on trade experience, John Kildunne delivers immaculate skimming, ceiling overboarding, plasterboarding, and external rendering across Warrington, Lymm, Stockton Heath, and surrounding Cheshire villages — always reliable, honest, and spotless when finished.
                </p>
                <div class="hero-ctas">
                    <a href="#book-quote" class="btn btn-primary btn-lg">Book a Free Quote Visit</a>
                    <a href="<?= h($phoneHref) ?>" class="btn btn-outline-light btn-lg">Call <?= h($phone) ?></a>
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

    <!-- Trust strip -->
    <div class="trust-bar">
        <div class="container trust-grid">
            <div class="trust-item">
                <div class="trust-icon" aria-hidden="true">35+</div>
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

    <!-- Services -->
    <section class="section" id="services">
        <div class="container">
            <div class="section-head">
                <span class="kicker">Plastering &amp; Rendering Services</span>
                <h2>Every Aspect of Internal &amp; External Plastering</h2>
                <p>From a single patch repair or Artex ceiling to full house renovations and exterior silicone render, every job receives the same care and attention to detail.</p>
            </div>
            <div class="services-grid">
                <article class="service-card">
                    <div>
                        <span class="service-num">01</span>
                        <h3>Skimming &amp; Re-Skimming</h3>
                        <p>Mirror-smooth British Gypsum multi-finish plastering over existing walls and ceilings, tired painted rooms, and new plasterboard — ready for your mist coat.</p>
                    </div>
                    <a href="#book-quote" class="service-link" data-service="Skimming & Re-Skimming">Request a quote &rarr;</a>
                </article>
                <article class="service-card">
                    <div>
                        <span class="service-num">02</span>
                        <h3>Artex Ceiling Overboarding</h3>
                        <p>Transform dated, textured, or cracked Artex ceilings into crisp, modern flat ceilings cleanly overboarded, taped, and skimmed without the dust of stripping.</p>
                    </div>
                    <a href="#book-quote" class="service-link" data-service="Artex Ceiling Overboarding">Request a quote &rarr;</a>
                </article>
                <article class="service-card">
                    <div>
                        <span class="service-num">03</span>
                        <h3>Plasterboarding &amp; Dry Lining</h3>
                        <p>Precision boarding, dot-and-dab, thermal insulated boards, and stud partition prep for extensions, kitchen diners, loft conversions, and media walls.</p>
                    </div>
                    <a href="#book-quote" class="service-link" data-service="Plasterboarding & Dry Lining">Request a quote &rarr;</a>
                </article>
                <article class="service-card">
                    <div>
                        <span class="service-num">04</span>
                        <h3>External Rendering</h3>
                        <p>Traditional sand &amp; cement render alongside breathable modern monocouche and silicone render systems with sharp bell-cast beads and window reveals.</p>
                    </div>
                    <a href="#book-quote" class="service-link" data-service="External Rendering">Request a quote &rarr;</a>
                </article>
                <article class="service-card">
                    <div>
                        <span class="service-num">05</span>
                        <h3>Full Renovations &amp; Stairwells</h3>
                        <p>Hallways, stairs, landings, bay windows, and whole-house renovations managed neatly in stages so you can keep living comfortably around the work.</p>
                    </div>
                    <a href="#book-quote" class="service-link" data-service="Full Renovation">Request a quote &rarr;</a>
                </article>
                <article class="service-card">
                    <div>
                        <span class="service-num">06</span>
                        <h3>Patch Repairs &amp; Blown Plaster</h3>
                        <p>Hacking off hollow or damp-damaged plaster, bonding coats, leak repairs, chased electrical/plumbing fill-ins, and seamless blending into existing walls.</p>
                    </div>
                    <a href="#book-quote" class="service-link" data-service="Patch Repair & Bonding">Request a quote &rarr;</a>
                </article>
            </div>
        </div>
    </section>

    <!-- About -->
    <section class="section section-alt" id="about">
        <div class="container about-grid">
            <div class="about-badge-panel">
                <img src="/assets/logo.png" width="210" height="210" alt="<?= h($biz) ?> crest" loading="lazy">
                <h3>Local Tradesman You Can Trust</h3>
                <p>Personal service from first phone call and quote visit straight through to the final trowel pass — never subbed out to strangers.</p>
            </div>
            <div>
                <span class="kicker">About John Kildunne</span>
                <h2>Proper Traditional Craftsmanship in Thelwall</h2>
                <p>
                    Based right in Thelwall (WA4), John Kildunne Plastering has built its reputation on word-of-mouth recommendations across Warrington, Lymm, Stockton Heath, Grappenhall, and Greater Manchester for more than three and a half decades.
                </p>
                <p>
                    Good plastering makes every decorator's job effortless and transforms how light moves across a room. Floors, staircases, kitchens, and woodwork are always carefully sheeted and taped up, schedules are kept honestly, and every job is left tidy at the end of the day.
                </p>
                <ul class="about-highlights">
                    <li><span class="check-dot" aria-hidden="true">&#10003;</span>On-time arrival &amp; honest updates</li>
                    <li><span class="check-dot" aria-hidden="true">&#10003;</span>Full floor &amp; furniture protection</li>
                    <li><span class="check-dot" aria-hidden="true">&#10003;</span>Clear written quotes &amp; invoices</li>
                    <li><span class="check-dot" aria-hidden="true">&#10003;</span>Domestic &amp; small commercial work</li>
                </ul>
                <a href="#book-quote" class="btn btn-green">Arrange a Free Quote Visit</a>
            </div>
        </div>
    </section>

    <!-- Curated Gallery -->
    <section class="section" id="work">
        <div class="container">
            <div class="section-head">
                <span class="kicker">Recent Projects</span>
                <h2>Our Work Gallery</h2>
                <p>A selection of finished skimming, vaulted ceilings, renovations, and external rendering. Tap any photo to inspect the finish up close.</p>
            </div>

            <?php if (!empty($photos)): ?>
                <div class="gallery-filters" role="group" aria-label="Filter gallery by type of work">
                    <button type="button" class="filter-btn active" data-filter="all">All Work</button>
                    <button type="button" class="filter-btn" data-filter="skimming">Skimming</button>
                    <button type="button" class="filter-btn" data-filter="ceilings">Ceilings</button>
                    <button type="button" class="filter-btn" data-filter="rendering">Rendering</button>
                    <button type="button" class="filter-btn" data-filter="renovations">Renovations</button>
                </div>

                <div class="gallery-grid <?= count($photos) > 4 ? 'has-many' : '' ?>" id="gallery-grid">
                    <?php foreach ($photos as $p):
                        $fullUrl = photo_url($p, false);
                        $thumbUrl = photo_url($p, true);
                        $cat = (string)($p['category'] ?? 'skimming');
                        $cap = (string)($p['caption'] ?? 'John Kildunne Plastering');
                    ?>
                        <figure class="gallery-card" data-category="<?= h($cat) ?>" data-full="<?= h($fullUrl) ?>" data-caption="<?= h($cap) ?>" tabindex="0" role="button" aria-label="Zoom photo: <?= h($cap) ?>">
                            <div class="gallery-card-img">
                                <img src="<?= h($thumbUrl) ?>" width="680" height="510" alt="<?= h($cap) ?>" loading="lazy">
                            </div>
                            <figcaption>
                                <span><?= h($cap) ?></span>
                                <span class="cat-tag"><?= h($catLabels[$cat] ?? ucfirst($cat)) ?></span>
                            </figcaption>
                        </figure>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p>Fresh project photos are being added shortly. Check out our <a href="<?= h($gbpUrl) ?>" target="_blank" rel="noopener">Google Business profile</a> in the meantime!</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- Reviews -->
    <section class="section section-dark" id="reviews">
        <div class="container">
            <div class="reviews-header">
                <div class="section-head" style="margin-bottom:0">
                    <span class="kicker">Customer Reviews</span>
                    <h2>What Local Homeowners Say</h2>
                    <p>Known across Thelwall and Warrington for glass-smooth finishes, reliability, and leaving every home spotless.</p>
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

    <!-- Quote Booking Section -->
    <section class="section section-alt" id="book-quote">
        <div class="container">
            <div class="section-head">
                <span class="kicker">Book Online in 60 Seconds</span>
                <h2>Book a Free Plastering Quote</h2>
                <p>Tell John what needs doing and pick a preferred time for him to pop round. You'll receive a confirmation email straight away, followed by a clear written quote.</p>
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
                        <!-- Anti-spam honeypot -->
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
                                    <option>Skimming &amp; Re-Skimming</option>
                                    <option>Artex Ceiling Overboarding</option>
                                    <option>Plasterboarding &amp; Dry Lining</option>
                                    <option>External Rendering</option>
                                    <option>Full Renovation</option>
                                    <option>Patch Repair &amp; Bonding</option>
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

    <!-- Local SEO Areas -->
    <section class="section" id="areas">
        <div class="container">
            <div class="section-head center">
                <span class="kicker">Local Coverage</span>
                <h2>Plastering Across Thelwall, Warrington &amp; Cheshire</h2>
                <p>Based in Thelwall (WA4), we regularly work for homeowners, landlords, and local builders across the following towns and villages.</p>
            </div>
            <div class="areas-cloud" style="justify-content:center">
                <?php foreach ($areas as $idx => $area): ?>
                    <span class="area-tag <?= $idx === 0 ? 'primary' : '' ?>"><?= h($area) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- FAQ -->
    <section class="section section-alt" id="faq">
        <div class="container">
            <div class="section-head center">
                <span class="kicker">Helpful Answers</span>
                <h2>Frequently Asked Questions</h2>
                <p>Quick answers on drying times, mist coating, Artex ceilings, and booking a visit.</p>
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
                    <li><a href="#services">Services</a></li>
                    <li><a href="#work">Our Work Gallery</a></li>
                    <li><a href="#reviews">Customer Reviews</a></li>
                    <li><a href="#book-quote">Book a Free Quote</a></li>
                    <li><a href="#faq">FAQ</a></li>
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
        <div class="lightbox-caption" id="lightbox-caption"></div>
    </div>
</div>

<script src="/assets/js/site.js?v=1" defer></script>
</body>
</html>
