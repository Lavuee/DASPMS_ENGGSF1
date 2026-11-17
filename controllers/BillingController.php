<?php
require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../services/activity_log.php';

require_once '../config/Database.php';
require_once '../models/Billing.php';
require_once __DIR__ . '/../views/components/done_popup.php';

requirePermission('billing.manage', '../views/auth/login.php');

if ($_SERVER["REQUEST_METHOD"] !== "POST" || !isset($_POST['action'])) {
    header("Location: ../views/staff/billing.php");
    exit;
}

$db = (new Database())->getConnection();
$billing = new Billing($db);

try {
    $action = $_POST['action'];

    if ($action === 'create_invoice') {
        $source = $_POST['source'] ?? '';
        $ref_id = intval($_POST['ref_id'] ?? 0);
        $created_by = intval($_SESSION['user_id']);

        if ($ref_id <= 0) {
            throw new Exception("Invalid billing reference.");
        }

        if ($source === 'job') {
            $result = $billing->createInvoice($ref_id, $created_by);
        } elseif ($source === 'part') {
            $result = $billing->createPartInvoice($ref_id, $created_by);
        } else {
            throw new Exception("Invalid invoice source.");
        }

        if ($result) {
            $_SESSION['success_message'] = ['Invoice generated', ($source === 'job' ? activityRef($db, 'Job order', $ref_id) : 'PO-' . intval($ref_id))];
        } else {
            $_SESSION['error_message'] = "Invoice already exists or could not be generated.";
        }
    } elseif ($action === 'pay') {
        $invoice_id = intval($_POST['invoice_id'] ?? 0);
        $user_id = intval($_SESSION['user_id']);
        $amount = floatval($_POST['amount'] ?? 0);
        $method = trim($_POST['payment_method'] ?? '');
        $reference_number = trim($_POST['reference_number'] ?? '');

        $allowed_methods = ['Cash', 'GCash', 'Bank Transfer', 'Cheque'];

        if ($invoice_id <= 0) {
            throw new Exception("Invalid invoice.");
        }

        if ($amount <= 0) {
            throw new Exception("Payment amount must be greater than zero.");
        }

        if (!in_array($method, $allowed_methods)) {
            throw new Exception("Invalid payment method.");
        }

        if (in_array($method, ['GCash', 'Bank Transfer', 'Cheque']) && $reference_number === '') {
            throw new Exception("Reference number is required for {$method} payments.");
        }

        if ($billing->receivePayment($invoice_id, $user_id, $amount, $method, $reference_number)) {
            logActivity($db, 'Recorded payment', 'Invoice', $invoice_id, activityRef($db, 'Invoice', $invoice_id),
                '₱' . number_format($amount, 2) . ' by ' . $method . ($reference_number !== '' ? ' (ref ' . $reference_number . ')' : ''));
            $stmtInv = $db->prepare("SELECT invoice_number, balance_due FROM invoice WHERE invoice_id = ? LIMIT 1");
            $stmtInv->execute([$invoice_id]);
            $inv = $stmtInv->fetch(PDO::FETCH_ASSOC) ?: ['invoice_number' => 'Invoice #' . $invoice_id, 'balance_due' => 0];
            $balanceLeft = floatval($inv['balance_due']);
            cpDoneQueue([
                'title' => 'Payment recorded',
                'detail' => $inv['invoice_number'] . ' · ' . cpDonePeso($amount) . ' · ' . $method,
                'note' => $balanceLeft > 0 ? 'Remaining balance: ' . cpDonePeso($balanceLeft) . '.' : 'This invoice is now fully paid.',
                'primary' => ['label' => 'View receipt', 'href' => '../print/print_invoice.php?invoice_id=' . $invoice_id,
                              'doc' => ['kind' => 'Invoice', 'ref' => $inv['invoice_number']]],
            ]);
        } else {
            $_SESSION['error_message'] = $billing->lastError !== '' ? $billing->lastError : "Unable to record payment. Please check the invoice balance.";
        }
    } else {
        throw new Exception("Invalid billing action.");
    }
} catch (Exception $e) {
    $_SESSION['error_message'] = userErrorMessage($e);
}

header("Location: ../views/staff/billing.php");
exit;
?>