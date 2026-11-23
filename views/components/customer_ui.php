<?php
/*
    Small view helpers for the customer portal pages (layout only, no data access).
    Styles live in assets/css/customer-portal.css.
*/
require_once __DIR__ . '/../../core/helpers.php';

function cpEscape($value) {
    // Decode first: records saved before text was stored as plain text still hold
    // entities like "&amp;", which would otherwise show on screen as "&amp;".
    return htmlspecialchars(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
}

/*
    Maps a status from the database to a badge colour class.
      pend  amber  - waiting on something
      prog  blue   - being worked on
      ready solid green - ready for pickup
      ok    light green - in stock / active / verified
      done  gray   - finished
      bad   red    - cancelled, rejected, unpaid, out of stock, failed
*/
function cpStatusClass($status) {
    $map = [
        'Pending' => 'pend',
        'Partial' => 'pend',
        'Awaiting Payment' => 'pend',
        'Pending Verification' => 'pend',
        'Low stock' => 'pend',
        'In Progress' => 'prog',
        'Approved' => 'prog',
        'Converted' => 'prog',
        'Ready for Pickup' => 'ready solid',
        'In stock' => 'ok',
        'Active' => 'ok',
        'Verified' => 'ok',
        'Completed' => 'done',
        'Paid' => 'done',
        'Not Required' => 'done',
        'No Invoice' => 'done',
        'Inactive' => 'done',
        'Archived' => 'done',
        'Cancelled' => 'bad',
        'Rejected' => 'bad',
        'Not Paid' => 'bad',
        'Out of stock' => 'bad',
        'Failed' => 'bad',
        'Expired' => 'bad',
    ];

    return $map[trim((string) $status)] ?? 'done';
}

// <span class="st ...">Label</span>; the label defaults to the status itself.
function cpBadge($status, $label = null) {
    $label = $label ?? $status;

    return '<span class="st ' . cpStatusClass($status) . '">' . cpEscape($label !== '' ? $label : 'N/A') . '</span>';
}

// Stock badge from a quantity and the part's low_stock_threshold (same rule as the inventory pages).
function cpStockBadge($quantity, $lowThreshold = 3) {
    $quantity = intval($quantity);

    if ($quantity <= 0) {
        return cpBadge('Out of stock');
    }

    if ($quantity <= intval($lowThreshold)) {
        return cpBadge('Low stock', 'Low stock · ' . $quantity . ' left');
    }

    return cpBadge('In stock', 'In stock · ' . $quantity);
}

// Part / service image, or a letter tile when there is no image (or it fails to load).
function cpThumb($src, $name, $class = '') {
    $letter = cpEscape(mb_strtoupper(mb_substr(trim(plainText($name, '?')), 0, 1)));

    if (empty($src)) {
        return '<span class="cp-letter ' . $class . '" aria-hidden="true">' . $letter . '</span>';
    }

    // On a broken image, swap in the letter tile (data-letter holds the letter).
    return '<img src="' . cpEscape($src) . '" alt="' . cpEscape(plainText($name, '')) . '" class="' . $class . '" loading="lazy"'
        . ' data-letter="' . $letter . '" onerror="cpLetterFallback(this)">';
}

// False for empty or placeholder text such as "N/A" (so brand lines can be skipped).
function cpHasValue($value) {
    return !in_array(strtoupper(plainText($value ?? '')), ['', 'N/A', 'NA', 'NONE', '-'], true);
}

// Same stock rule as cpStockBadge(), drawn as the outline pill used on the details pages.
function cpStockPill($quantity, $lowThreshold = 3) {
    return str_replace('class="st ', 'class="cpd-pill ', cpStockBadge($quantity, $lowThreshold));
}

function cpMoney($amount) {
    return '₱' . number_format(floatval($amount), 2);
}

/*
    Session messages, shown once:
    - success_message -> small pop-up (toast) that closes by itself. A controller may set a string,
      or [title, detail] for a short title with a detail line, e.g. ['Part updated', 'Capacitors'].
    - error_message   -> red bar at the top of the page (stays until closed, so it can be read while fixing).
    A finished transaction (cpDoneQueue in views/components/done_popup.php) shows as the "done" pop-up instead.
*/
function cpFlash() {
    cpDonePopup();

    if (!empty($_SESSION['success_message'])) {
        $success = $_SESSION['success_message'];
        unset($_SESSION['success_message']);
        if (empty($_SESSION['cp_toast'])) {
            $_SESSION['cp_toast'] = is_array($success)
                ? [true, (string) ($success[0] ?? ''), (string) ($success[1] ?? '')]
                : [true, (string) $success, ''];
        }
    }
    cpToastQueued();

    if (!empty($_SESSION['error_message'])) {
        ?>
        <div class="cp-flash cp-flash-bad" role="alert">
            <span class="cp-flash-icon" aria-hidden="true">!</span>
            <span class="cp-flash-text"><?= cpEscape($_SESSION['error_message']) ?></span>
            <button type="button" class="cp-flash-close" aria-label="Dismiss" onclick="this.parentElement.remove()">&times;</button>
        </div>
        <?php
        unset($_SESSION['error_message']);
    }
}

// The "done" pop-up: green check, title, details and the next step. Opened by customer-portal.js.
function cpDonePopup() {
    if (empty($_SESSION['cp_done']) || !is_array($_SESSION['cp_done'])) {
        return;
    }

    $popup = $_SESSION['cp_done'];
    unset($_SESSION['cp_done']);
    $primary = $popup['primary'] ?? null;
    $doc = $primary['doc'] ?? null;
    ?>
    <div class="cp-done" data-cp-done role="dialog" aria-modal="true" aria-labelledby="cpDoneTitle" hidden>
        <div class="cp-done-box">
            <button type="button" class="cp-done-x" data-cp-done-close aria-label="Close">&times;</button>
            <div class="cp-done-check" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.2 4.2L19 7"/></svg>
            </div>
            <h2 class="cp-done-title" id="cpDoneTitle"><?= cpEscape($popup['title'] ?? 'Done') ?></h2>
            <?php if (!empty($popup['detail'])): ?>
                <p class="cp-done-detail"><?= cpEscape($popup['detail']) ?></p>
            <?php endif; ?>
            <?php if (!empty($popup['note'])): ?>
                <p class="cp-done-note"><?= cpEscape($popup['note']) ?></p>
            <?php endif; ?>
            <div class="cp-done-actions">
                <?php if ($primary): ?>
                    <a href="<?= cpEscape($primary['href']) ?>" class="cp-btn cp-btn-olive" data-cp-done-primary
                       <?php if ($doc): ?>target="_blank" data-sp-doc data-sp-doc-kind="<?= cpEscape($doc['kind'] ?? '') ?>" data-sp-doc-ref="<?= cpEscape($doc['ref'] ?? '') ?>"<?php endif; ?>><?= cpEscape($primary['label']) ?></a>
                <?php endif; ?>
                <?php // With no next step, Done is the one (orange) button ?>
                <button type="button" class="cp-btn <?= $primary ? 'cp-btn-line' : 'cp-btn-olive' ?>" data-cp-done-close>Done</button>
            </div>
        </div>
    </div>
    <?php
}

// One pop-up message queued by a controller ($_SESSION['cp_toast'] = [ok, title, detail]); shown by cpToast in customer-portal.js
function cpToastQueued() {
    if (empty($_SESSION['cp_toast'])) {
        return;
    }

    [$ok, $title, $detail] = array_pad((array) $_SESSION['cp_toast'], 3, '');
    unset($_SESSION['cp_toast']);
    ?>
    <div data-cp-toast data-ok="<?= $ok ? '1' : '0' ?>" data-title="<?= cpEscape($title) ?>" data-detail="<?= cpEscape($detail) ?>" hidden></div>
    <?php
}

// Standard page header: small label, big title, one line of description, buttons on the right.
function cpPageHead($title, $lead, $actionsHtml = '') {
    ?>
    <header class="cp-pagehead">
        <div class="cp-pagehead-text">
            <p class="cp-label">Customer portal</p>
            <h1 class="cp-title"><?= cpEscape($title) ?></h1>
            <p class="cp-lead"><?= cpEscape($lead) ?></p>
        </div>
        <?php if ($actionsHtml !== ''): ?>
            <div class="cp-pagehead-actions"><?= $actionsHtml ?></div>
        <?php endif; ?>
    </header>
    <?php
}

// Numbered section heading: "01  MY VEHICLES ............ + ADD VEHICLE"
function cpSectionHead($number, $title, $linkHtml = '') {
    ?>
    <div class="cp-sec-head">
        <h2><span class="cp-sec-num"><?= cpEscape($number) ?></span><?= cpEscape($title) ?></h2>
        <?php if ($linkHtml !== ''): ?>
            <div class="cp-sec-link"><?= $linkHtml ?></div>
        <?php endif; ?>
    </div>
    <?php
}

// <head> tags shared by every customer page (after the page's own <title>).
function cpHeadAssets() {
    $base = __DIR__ . '/../../assets';
    ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../../assets/css/style.css?v=<?= filemtime($base . '/css/style.css') ?>">
    <link rel="stylesheet" href="../../assets/css/customer-portal.css?v=<?= filemtime($base . '/css/customer-portal.css') ?>">
    <script>function cpLetterFallback(img){var s=document.createElement('span');s.className='cp-letter';s.setAttribute('aria-hidden','true');s.textContent=img.getAttribute('data-letter')||'';img.replaceWith(s);}</script>
    <script>document.documentElement.classList.add('js');window.__motionFallback=setTimeout(function(){document.documentElement.classList.add('reveal-all');},3000);</script>
    <script src="../../assets/js/motion.js?v=<?= filemtime($base . '/js/motion.js') ?>" defer></script>
    <script src="../../assets/js/customer-portal.js?v=<?= filemtime($base . '/js/customer-portal.js') ?>" defer></script>
    <?php
}
