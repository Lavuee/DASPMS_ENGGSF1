<?php
/*
    "Download Excel (CSV)" for list pages (Invoice History, Parts Inventory).

    The button is a link with data-sp-export inside the page's [data-sp-filter] bar. When clicked,
    assets/js/staff-portal.js adds the filters on screen: chip=, type=, q= (status chip, type select, search).
    The page then calls csvFilterMatches() for each row with the same values the table uses, so the file
    holds exactly the rows the user was looking at.

    File format (opens cleanly in Excel):
      - UTF-8 with a byte-order mark, so ñ and ₱ show correctly
      - a few title lines (shop, report, filters, date), a blank line, then one table with a header row
      - amounts as plain numbers with 2 decimals (no peso sign or commas) so Excel can add them
      - dates as YYYY-MM-DD, which Excel reads as real dates
*/

function csvWanted() {
    return ($_GET['export'] ?? '') === 'csv';
}

// Filters from the screen: ['chip' => 'paid', 'type' => 'Service', 'q' => 'juan']
function csvFilters() {
    return [
        'chip' => strtolower(trim((string) ($_GET['chip'] ?? 'all'))) ?: 'all',
        'type' => trim((string) ($_GET['type'] ?? 'all')) ?: 'all',
        'q' => strtolower(trim((string) ($_GET['q'] ?? ''))),
    ];
}

// Same rule as the table filter in staff-portal.js: search text, type, and status chip
function csvFilterMatches(array $filters, $searchText, $type, $statusKeys) {
    $text = preg_replace('/\s+/', ' ', strtolower((string) $searchText));
    $q = preg_replace('/\s+/', ' ', $filters['q']);

    if ($q !== '' && strpos($text, $q) === false) return false;
    if ($filters['type'] !== 'all' && (string) $type !== $filters['type']) return false;
    if ($filters['chip'] !== 'all' && !in_array($filters['chip'], (array) $statusKeys, true)) return false;

    return true;
}

// Human line for the file header: "Status: Not paid · Type: Service · Search: juan"
function csvFilterLine(array $filters, array $chipLabels = []) {
    $parts = [];
    if ($filters['chip'] !== 'all') $parts[] = 'Status: ' . ($chipLabels[$filters['chip']] ?? $filters['chip']);
    if ($filters['type'] !== 'all') $parts[] = 'Type: ' . $filters['type'];
    if ($filters['q'] !== '') $parts[] = 'Search: "' . $filters['q'] . '"';
    return $parts ? implode(' · ', $parts) : 'None (all records)';
}

// Starts the download and returns the output handle
function csvOpen($filename) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $filename) . '"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF";
    return fopen('php://output', 'w');
}

function csvMoney($value) {
    return number_format(floatval($value), 2, '.', '');
}

function csvDate($value) {
    return !empty($value) ? date('Y-m-d', strtotime($value)) : '';
}

// Stored text can be HTML-escaped (e.g. "&amp;"); the file needs the plain characters
function csvText($value) {
    return trim(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}
