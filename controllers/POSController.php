<?php
require_once __DIR__ . '/../core/auth.php';

require_once '../config/Database.php';
require_once '../models/POS.php';
require_once __DIR__ . '/../services/activity_log.php';
require_once __DIR__ . '/../views/components/done_popup.php';

requirePermission('pos.use', '../views/auth/login.php');

$database = new Database();
$db = $database->getConnection();
$pos = new POS($db);

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action']) && $_POST['action'] === 'checkout') {

    try {
        $items = [];

        if (isset($_POST['part_ids']) && is_array($_POST['part_ids'])) {
            for ($i = 0; $i < count($_POST['part_ids']); $i++) {
                $part_id = intval($_POST['part_ids'][$i] ?? 0);
                $qty = intval($_POST['part_qtys'][$i] ?? 0);

                if ($part_id > 0 && $qty > 0) {
                    $items[] = [
                        'id' => $part_id,
                        'qty' => $qty
                    ];
                }
            }
        }

        if (empty($items)) {
            throw new Exception("Cannot process an empty transaction.");
        }

        $customer_type = trim($_POST['customer_type'] ?? 'Walk-in');
        $customer_id = !empty($_POST['customer_id']) ? intval($_POST['customer_id']) : null;

        $walkin_customer_name = trim($_POST['walkin_customer_name'] ?? '');
        $walkin_contact_number = trim($_POST['walkin_contact_number'] ?? '');
        $walkin_address = trim($_POST['walkin_address'] ?? '');

        $allowed_customer_types = ['Walk-in', 'Registered'];

        if (!in_array($customer_type, $allowed_customer_types)) {
            throw new Exception("Invalid customer type.");
        }

        if ($customer_type === 'Registered') {
            if (!$customer_id || $customer_id <= 0) {
                throw new Exception("Check the customer's email first.");
            }

            // The customer must have a linked, active user account (found by email on the POS page)
            $stmtAccount = $db->prepare("SELECT 1 FROM customer WHERE customer_id = ? AND user_id IS NOT NULL AND status = 'Active'");
            $stmtAccount->execute([$customer_id]);
            if (!$stmtAccount->fetchColumn()) {
                throw new Exception("That customer has no registered account.");
            }

            $walkin_customer_name = '';
            $walkin_contact_number = '';
            $walkin_address = '';
        }

        if ($customer_type === 'Walk-in') {
            $customer_id = null;

            if ($walkin_customer_name !== '' && strlen($walkin_customer_name) > 150) {
                throw new Exception("Walk-in customer name must not exceed 150 characters.");
            }

            if ($walkin_contact_number !== '' && !preg_match('/^09\d{9}$/', $walkin_contact_number)) {
                throw new Exception("Incorrect contact number. Use 11 digits starting with 09.");
            }

            if ($walkin_address !== '' && strlen($walkin_address) > 255) {
                throw new Exception("Walk-in address must not exceed 255 characters.");
            }
        }

        $payment_method = trim($_POST['payment_method'] ?? '');
        $reference_number = trim($_POST['reference_number'] ?? '');

        $allowed_methods = ['Cash', 'GCash', 'Bank Transfer', 'Cheque'];

        if (!in_array($payment_method, $allowed_methods)) {
            throw new Exception("Invalid payment method.");
        }

        if (in_array($payment_method, ['GCash', 'Bank Transfer', 'Cheque']) && $reference_number === '') {
            throw new Exception("Reference number is required for {$payment_method} payments.");
        }

        if ($payment_method === 'Cash') {
            $reference_number = '';
        }

        $data = [
            'customer_type' => $customer_type,
            'customer_id' => $customer_id,
            'walkin_customer_name' => $walkin_customer_name,
            'walkin_contact_number' => $walkin_contact_number,
            'walkin_address' => $walkin_address,
            'processed_by' => intval($_SESSION['user_id']),
            'payment_method' => $payment_method,
            'reference_number' => $reference_number
        ];

        $result = $pos->checkout($data, $items);

        if ($result['success']) {
            $receiptNo = 'POS-' . str_pad($result['pos_id'], 5, '0', STR_PAD_LEFT);
            cpDoneQueue([
                'title' => 'Sale complete',
                'detail' => $receiptNo . ' · ' . cpDonePeso($result['total_amount']) . ' · ' . $payment_method,
                'note' => 'The parts were deducted from stock. Give the customer the receipt.',
                'primary' => ['label' => 'View receipt', 'href' => '../print/print_pos_receipt.php?pos_id=' . $result['pos_id'],
                              'doc' => ['kind' => 'Sales receipt', 'ref' => $receiptNo]],
            ]);
        } else {
            $_SESSION['error_message'] = $result['message'];
        }

    } catch (Exception $e) {
        $_SESSION['error_message'] = userErrorMessage($e);
    }

    header("Location: ../views/staff/pos.php");
    exit;
}

// Void a sale entered by mistake (SRS: Owner only). Keeps the sale number, restores stock, logs it.
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['action'] ?? '') === 'void') {
    if (!can('pos.void')) {
        $_SESSION['error_message'] = "Only the Owner can void a sale.";
    } else {
        $posId = intval($_POST['pos_id'] ?? 0);
        $reason = trim($_POST['void_reason'] ?? '');
        $result = $pos->void($posId, intval($_SESSION['user_id']), $reason);

        if ($result['success']) {
            $receiptNo = 'POS-' . str_pad($posId, 5, '0', STR_PAD_LEFT);
            logActivity($db, 'Voided sale', 'POS sale', $posId, $receiptNo, 'Amount ₱' . number_format($result['total_amount'], 2) . '. Reason: ' . $reason);
            $_SESSION['success_message'] = ['Sale voided', $receiptNo . ' · parts are back in stock'];
        } else {
            $_SESSION['error_message'] = $result['message'];
        }
    }

    header("Location: ../views/staff/pos.php");
    exit;
}

header("Location: ../views/staff/pos.php");
exit;
?>