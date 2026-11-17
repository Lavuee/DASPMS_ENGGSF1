<?php
/*
    Customer actions on their own parts orders (SRS 3.2 Cancel Order, UC16).
    The customer is taken from the logged-in account, never from the form.
*/

require_once __DIR__ . '/../core/auth.php'; // session + CSRF / same-origin check on POST

require_once '../config/Database.php';
require_once '../models/PartOrder.php';

requirePermission('shop.purchase', '../views/auth/login.php');

function redirectCustomerOrders() {
    header("Location: ../views/customer/dashboard_customer.php#orderStatusSection");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST" || ($_POST['action'] ?? '') !== 'cancel_customer_order') {
    redirectCustomerOrders();
}

$db = (new Database())->getConnection();

try {
    $userId = intval($_SESSION['user_id'] ?? 0);

    $stmt = $db->prepare("SELECT customer_id FROM customer WHERE user_id = ? AND status = 'Active' LIMIT 1");
    $stmt->execute([$userId]);
    $customerId = intval($stmt->fetchColumn());

    if ($customerId <= 0) {
        throw new Exception("Customer profile not found.");
    }

    $orderId = intval($_POST['order_id'] ?? 0);
    if ($orderId <= 0) {
        throw new Exception("Order not found.");
    }

    // Reason from the dropdown; "Other" uses the short text the customer typed
    $allowedReasons = ['Changed my mind', 'Ordered the wrong part', 'Found it elsewhere', 'Other'];
    $reason = trim($_POST['cancel_reason'] ?? '');
    if (!in_array($reason, $allowedReasons, true)) {
        throw new Exception("Please choose a reason for cancelling.");
    }
    if ($reason === 'Other') {
        $reason = trim($_POST['cancel_reason_other'] ?? '');
        if ($reason === '') {
            throw new Exception("Please type the reason for cancelling.");
        }
    }

    (new PartOrder($db))->cancelByCustomer($orderId, $customerId, $userId, $reason);
    $_SESSION['success_message'] = ['Order cancelled', 'PO-' . $orderId];
} catch (Exception $e) {
    $_SESSION['error_message'] = userErrorMessage($e);
}

redirectCustomerOrders();
