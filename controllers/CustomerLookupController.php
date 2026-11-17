<?php
/*
    POS: find a registered customer by the email they signed up with (read-only).
    GET ?email=...  ->  JSON
      found:     { found: true, customer_id, name, contact (masked), verified }
      not found: { found: false, reason: "invalid" | "none" }
    Staff only, same guard as StaffSearchController.php.
*/
require_once __DIR__ . '/../includes/auth.php';
require_once '../config/Database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isLoggedIn() || ($_SESSION['role'] ?? '') === 'Customer') {
    http_response_code(403);
    echo json_encode(['found' => false, 'reason' => 'forbidden']);
    exit;
}

$email = strtolower(trim((string) ($_GET['email'] ?? '')));

if ($email === '' || strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['found' => false, 'reason' => 'invalid']);
    exit;
}

// "09171234567" -> "0917•••••67": enough for the cashier to confirm with the customer
function maskContactNumber($number) {
    $digits = preg_replace('/\D/', '', (string) $number);
    if (strlen($digits) < 7) {
        return $digits === '' ? '' : str_repeat('•', strlen($digits));
    }
    return substr($digits, 0, 4) . str_repeat('•', strlen($digits) - 6) . substr($digits, -2);
}

try {
    $db = (new Database())->getConnection();

    $stmt = $db->prepare("
        SELECT c.customer_id, c.first_name, c.last_name, c.contact_number, u.is_verified, u.is_active
        FROM customer c
        JOIN user u ON u.user_id = c.user_id
        WHERE LOWER(u.email) = ? AND c.status = 'Active'
        LIMIT 1
    ");
    $stmt->execute([$email]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo json_encode(['found' => false, 'reason' => 'none']);
        exit;
    }

    echo json_encode([
        'found' => true,
        'customer_id' => intval($row['customer_id']),
        'name' => trim($row['first_name'] . ' ' . $row['last_name']),
        'contact' => maskContactNumber($row['contact_number']),
        'verified' => intval($row['is_verified']) === 1,
    ]);
} catch (Exception $e) {
    error_log('CustomerLookupController: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['found' => false, 'reason' => 'error']);
}
