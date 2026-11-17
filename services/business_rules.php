<?php
/*
    Shop business rules from the SRS / business profile, kept in one place.

      - Minimum service fee: ₱450. Only the Owner may set a lower rate
        (Business Profile 2.4b "Pricing Override Policy", SRS UC18).
      - Down payment: at least 50% of the estimate for services that require one
        (SRS 1.2, UC20).
      - Credit period: unpaid service bills are due 7 days after the invoice
        (SRS 1.3 "Credit Period", Business Profile 2.1A).
*/

const MIN_SERVICE_FEE = 450.00;
const DOWN_PAYMENT_RATE = 0.50;
const SERVICE_CREDIT_DAYS = 7;
// Web orders hold their parts from "Ready for Pickup"; unpaid ones are released after this many days.
const RESERVATION_HOLD_DAYS = 3;

function canOverrideMinimumServiceFee() {
    return ($_SESSION['role'] ?? '') === 'Owner';
}

// Throws when a service/labor amount is below the shop minimum and the user is not the Owner.
function enforceMinimumServiceFee($amount, $label = 'Service fee') {
    if (floatval($amount) < MIN_SERVICE_FEE && !canOverrideMinimumServiceFee()) {
        throw new Exception(
            $label . ' cannot be lower than the ₱' . number_format(MIN_SERVICE_FEE, 2)
            . ' minimum service fee. Only the Owner can approve a lower rate.'
        );
    }
}

// 50% of the estimate, rounded up to the centavo so it never falls below half.
function minimumDownPayment($estimatedCost) {
    return ceil(floatval($estimatedCost) * DOWN_PAYMENT_RATE * 100) / 100;
}

// Due date for a new service invoice (Y-m-d).
function serviceCreditDueDate($issuedDate = null) {
    $base = $issuedDate ? strtotime($issuedDate) : time();

    return date('Y-m-d', strtotime('+' . SERVICE_CREDIT_DAYS . ' days', $base));
}

// True when an unpaid service bill is past its due date.
function isInvoiceOverdue($invoiceType, $paymentStatus, $dueDate) {
    return $invoiceType === 'Service'
        && $paymentStatus !== 'Paid'
        && !empty($dueDate)
        && strtotime($dueDate) < strtotime(date('Y-m-d'));
}

// Number of overdue service bills (for dashboards and alerts).
function countOverdueServiceInvoices(PDO $db) {
    $stmt = $db->query("
        SELECT COUNT(*)
        FROM invoice
        WHERE invoice_type = 'Service'
          AND payment_status <> 'Paid'
          AND is_voided = 0
          AND due_date IS NOT NULL
          AND due_date < CURDATE()
    ");

    return intval($stmt->fetchColumn());
}

/*
    SRS 3.1.a: a payment reference number (GCash, bank transfer, cheque) may only be used once.
    Compared without spaces or dashes and ignoring case. Looks in recorded payments (not on voided
    invoices), web-order GCash references (not on cancelled orders) and POS sales (not voided).
    PayMongo checkout/session ids are made by the system and are not checked.
    $excludeOrderId skips a web order's own reference (and the invoice payment copied from it).
    Returns ['where' => 'INV-... / PO-12 / POS-00021', 'date' => 'Oct 14, 2026'] or null.
*/
function paymentReferenceInUse(PDO $db, $reference, $excludePaymentId = null, $excludeOrderId = null) {
    $key = strtoupper(str_replace([' ', '-'], '', trim((string) $reference)));

    if ($key === '') {
        return null;
    }

    $norm = function ($column) {
        return "UPPER(REPLACE(REPLACE(TRIM($column), ' ', ''), '-', ''))";
    };

    $checks = [
        [
            "SELECT i.invoice_number AS ref_where, p.payment_date AS used_at
             FROM payment p
             JOIN invoice i ON i.invoice_id = p.invoice_id
             WHERE i.is_voided = 0 AND " . $norm('p.reference_number') . " = ?
               AND (? IS NULL OR p.payment_id <> ?)
               AND (? IS NULL OR i.part_order_id IS NULL OR i.part_order_id <> ?)
             ORDER BY p.payment_date LIMIT 1",
            [$key, $excludePaymentId, $excludePaymentId, $excludeOrderId, $excludeOrderId],
        ],
        [
            "SELECT CONCAT('PO-', po.order_id) AS ref_where, po.order_date AS used_at
             FROM part_order po
             WHERE po.status <> 'Cancelled' AND " . $norm('po.gcash_reference') . " = ?
               AND (? IS NULL OR po.order_id <> ?)
             ORDER BY po.order_date LIMIT 1",
            [$key, $excludeOrderId, $excludeOrderId],
        ],
        [
            "SELECT CONCAT('POS-', LPAD(pt.pos_id, 5, '0')) AS ref_where, pt.transaction_date AS used_at
             FROM pos_transaction pt
             WHERE pt.status <> 'Cancelled' AND pt.voided_at IS NULL AND " . $norm('pt.reference_number') . " = ?
             ORDER BY pt.transaction_date LIMIT 1",
            [$key],
        ],
    ];

    foreach ($checks as [$sql, $params]) {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            return ['where' => $row['ref_where'], 'date' => date('M j, Y', strtotime($row['used_at']))];
        }
    }

    return null;
}

// Stops a save when the reference was already used (message shown to staff).
function assertPaymentReferenceUnused(PDO $db, $reference, $excludePaymentId = null, $excludeOrderId = null) {
    $match = paymentReferenceInUse($db, $reference, $excludePaymentId, $excludeOrderId);

    if ($match) {
        throw new Exception("Reference number " . trim((string) $reference) . " was already used on {$match['where']} ({$match['date']}). Please check the receipt and enter the correct reference number.");
    }
}
