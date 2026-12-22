<?php
declare(strict_types=1);

/**
 * Official Google Places API (New v1) sync for John Kildunne Plastering.
 * Fetches business rating, total review count, latest Google reviews, and work photos,
 * saving photos locally to public/uploads/gallery/ so they can be curated, hidden, or deleted.
 */
function http_json_request(string $url, string $method = 'GET', array $headers = [], ?string $body = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        throw new RuntimeException('Network error: ' . $err);
    }
    $data = json_decode($raw, true);
    if ($code >= 400) {
        $msg = $data['error']['message'] ?? substr($raw, 0, 240);
        throw new RuntimeException("Google API HTTP $code: $msg");
    }
    return is_array($data) ? $data : [];
}

function download_binary(string $url): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_MAXREDIRS      => 5,
    ]);
    $bin = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($bin === false || $code >= 400 || strlen($bin) < 200) {
        throw new RuntimeException("Photo download failed (HTTP $code $err)");
    }
    return $bin;
}

function google_sync_place(string $apiKey, string $placeId = ''): array
{
    $apiKey = trim($apiKey);
    if ($apiKey === '') {
        throw new RuntimeException('Add your Google Places API key first in Settings → Google & SEO.');
    }

    // Step 1: Discover Place ID automatically if not supplied
    $placeId = trim($placeId);
    if ($placeId === '') {
        $search = http_json_request(
            'https://places.googleapis.com/v1/places:searchText',
            'POST',
            [
                'Content-Type: application/json',
                'X-Goog-Api-Key: ' . $apiKey,
                'X-Goog-FieldMask: places.id,places.displayName,places.formattedAddress',
            ],
            json_encode(['textQuery' => 'John Kildunne Plastering Thelwall Warrington'])
        );
        $first = $search['places'][0] ?? null;
        if (!$first || empty($first['id'])) {
            throw new RuntimeException('Could not find "John Kildunne Plastering Thelwall" automatically. Paste the Place ID manually in Settings.');
        }
        $placeId = (string)$first['id'];
        set_setting('google_place_id', $placeId);
    }

    // Step 2: Fetch place rating, reviews, and photo references
    $fields = 'id,displayName,rating,userRatingCount,googleMapsUri,reviews,photos';
    $url = 'https://places.googleapis.com/v1/places/' . rawurlencode($placeId);
    $data = http_json_request($url, 'GET', [
        'X-Goog-Api-Key: ' . $apiKey,
        'X-Goog-FieldMask: ' . $fields,
    ]);

    if (!empty($data['rating'])) {
        set_setting('google_rating', number_format((float)$data['rating'], 1));
    }
    if (!empty($data['userRatingCount'])) {
        set_setting('google_review_count', (string)(int)$data['userRatingCount']);
    }

    // Step 3: Import / update Google reviews
    $addedReviews = 0;
    $updatedReviews = 0;
    $now = date('c');
    foreach (($data['reviews'] ?? []) as $rev) {
        $author = trim((string)($rev['authorAttribution']['displayName'] ?? 'Google Reviewer'));
        $rating = max(1, min(5, (int)($rev['rating'] ?? 5)));
        $text = trim((string)($rev['text']['text'] ?? $rev['originalText']['text'] ?? ''));
        $rel = trim((string)($rev['relativePublishTimeDescription'] ?? ''));
        $extId = trim((string)($rev['name'] ?? ($author . '|' . substr($text, 0, 40))));
        if ($text === '') continue;

        $exists = q('SELECT id FROM reviews WHERE external_id = ?', [$extId])->fetch();
        if ($exists) {
            q('UPDATE reviews SET rating = ?, review_text = ?, relative_date = ? WHERE id = ?', [$rating, $text, $rel, $exists['id']]);
            $updatedReviews++;
        } else {
            q(
                'INSERT INTO reviews (author_name, rating, review_text, relative_date, owner_reply, source, external_id, is_visible, sort_order, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)',
                [$author, $rating, $text, $rel, '', 'google', $extId, 100, $now]
            );
            $addedReviews++;
        }
    }

    // Step 4: Download Google Business photos locally (skip any photo already imported by external_id)
    $addedPhotos = 0;
    $skippedPhotos = 0;
    $destDir = PUBLIC_ROOT . '/uploads/gallery';
    $photosList = array_slice($data['photos'] ?? [], 0, 20);
    foreach ($photosList as $ph) {
        $name = trim((string)($ph['name'] ?? ''));
        if ($name === '') continue;
        $extId = sha1($name);
        $exists = q('SELECT id FROM photos WHERE external_id = ?', [$extId])->fetch();
        if ($exists) {
            $skippedPhotos++;
            continue;
        }
        $mediaUrl = 'https://places.googleapis.com/v1/' . $name . '/media?maxWidthPx=1400&key=' . rawurlencode($apiKey);
        $tmp = tempnam(sys_get_temp_dir(), 'jkpg_');
        try {
            $bin = download_binary($mediaUrl);
            file_put_contents($tmp, $bin);
            $base = 'gbp-' . substr($extId, 0, 12);
            $saved = save_resized_image($tmp, $destDir, $base, 1400, 680);
            if ($saved) {
                $attr = trim((string)($ph['authorAttributions'][0]['displayName'] ?? ''));
                $caption = $attr ? "Work photo via Google ($attr)" : 'John Kildunne Plastering — Google Business photo';
                q(
                    'INSERT INTO photos (filename, thumb_file, storage_dir, caption, category, source, external_id, is_visible, sort_order, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)',
                    [$saved['filename'], $saved['thumb_file'], 'uploads/gallery', $caption, 'skimming', 'google', $extId, 50, $now]
                );
                $addedPhotos++;
            }
        } catch (Throwable) {
            // Continue syncing remaining photos if one fails
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    }

    set_setting('google_last_sync', $now);
    return [
        'place_id'        => $placeId,
        'place_name'      => $data['displayName']['text'] ?? 'John Kildunne Plastering',
        'rating'          => get_setting('google_rating'),
        'review_count'    => (int)get_setting('google_review_count'),
        'reviews_added'   => $addedReviews,
        'reviews_updated' => $updatedReviews,
        'photos_added'    => $addedPhotos,
        'photos_skipped'  => $skippedPhotos,
    ];
}
