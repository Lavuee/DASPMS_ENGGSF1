<?php
/*
    "Done" pop-up for finished transactions (sale, payment, down payment, new job order,
    approved request, reservation, service request, GCash payment).
    A controller queues it before redirecting; cpFlash() in views/components/customer_ui.php prints it
    and assets/js/customer-portal.js opens it. Same look in the staff and customer portals.

    cpDoneQueue([
        'title'   => 'Sale complete',
        'detail'  => 'POS-00023 · ₱500.00 · Cash',      // monospace line
        'note'    => 'Give the customer the receipt.',  // optional
        'primary' => ['label' => 'View receipt', 'href' => '../print/print_pos_receipt.php?pos_id=23',
                      'doc' => ['kind' => 'Sales receipt', 'ref' => 'POS-00023']],  // 'doc' opens the staff receipt viewer
    ]);
*/

function cpDoneQueue(array $popup) {
    $_SESSION['cp_done'] = $popup;
}

function cpDonePeso($amount) {
    return '₱' . number_format(floatval($amount), 2);
}

// "JO-AB12C · Juan Dela Cruz · NBC 5821" for the job order pop-ups
function cpDoneJobLine(PDO $db, $jobNumber) {
    $stmt = $db->prepare("
        SELECT jo.job_order_number, c.first_name, c.last_name, v.plate_number
        FROM job_order jo
        LEFT JOIN customer c ON c.customer_id = jo.customer_id
        LEFT JOIN vehicle v ON v.vehicle_id = jo.vehicle_id
        WHERE jo.job_order_number = ?
        LIMIT 1
    ");
    $stmt->execute([$jobNumber]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return (string) $jobNumber;
    }

    $parts = [$row['job_order_number']];
    $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
    if ($name !== '') $parts[] = $name;
    if (!empty($row['plate_number'])) $parts[] = $row['plate_number'];

    return implode(' · ', $parts);
}
