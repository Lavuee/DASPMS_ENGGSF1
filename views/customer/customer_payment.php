<?php
/*
    "Review your GCash payment": shown after reserving with GCash and from "Pay with GCash" in
    My Orders, before the customer goes to PayMongo's own checkout page (which DASPMS cannot style).
    It only shows the order; "Continue to GCash" posts to controllers/PaymentController.php
    (action=pay), the same as before, so paying and confirming work exactly as they did.
*/
require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../services/online_payment.php';
require_once __DIR__ . '/../../config/Database.php';

requirePermission('shop.pay_online');

$db = (new Database())->getConnection();
$customerId = intval($_SESSION['customer_id'] ?? 0);
$orderId = intval($_GET['order_id'] ?? 0);

// If this order was already paid on PayMongo, the check below sends the customer back to My Orders
syncPendingOnlinePayments($db, $customerId, $orderId, 3);

$stmt = $db->prepare("
    SELECT order_id, order_date, status, total_amount, payment_method, gcash_payment_amount,
           gcash_verification_status, preferred_pickup_date, preferred_pickup_time
    FROM part_order
    WHERE order_id = ? AND customer_id = ?
    LIMIT 1
");
$stmt->execute([$orderId, $customerId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

// Only a pending order still waiting for its GCash payment can be paid here
if (!$order || $order['status'] !== 'Pending' || ($order['gcash_verification_status'] ?? '') !== 'Awaiting Payment'
        || !in_array($order['payment_method'], ['GCash Down Payment', 'GCash Full Payment'], true)) {
    $_SESSION['error_message'] = !$order
        ? "Order not found."
        : "This order does not need a GCash payment right now.";
    header("Location: dashboard_customer.php#myOrdersSection");
    exit;
}

$stmtItems = $db->prepare("
    SELECT p.part_id, p.part_name, p.image, poi.quantity, poi.unit_price
    FROM part_order_item poi
    JOIN part p ON p.part_id = poi.part_id
    WHERE poi.order_id = ?
    ORDER BY poi.order_item_id
");
$stmtItems->execute([$orderId]);
$items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

$isFull = $order['payment_method'] === 'GCash Full Payment';
$total = floatval($order['total_amount']);
$payNow = $isFull ? $total : min(floatval($order['gcash_payment_amount']), $total);
$balance = max($total - $payNow, 0);
$onlineAvailable = paymongoIsConfigured();

$pickup = '';
if (!empty($order['preferred_pickup_date'])) {
    $pickup = date('M j, Y', strtotime($order['preferred_pickup_date']))
        . (!empty($order['preferred_pickup_time']) ? ' · ' . date('g:i A', strtotime($order['preferred_pickup_time'])) : '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Pay with GCash - Norily's Customer Portal</title>
<link rel="icon" type="image/png" href="../../assets/images/logo.png">
<?php require_once __DIR__ . '/../components/customer_ui.php'; cpHeadAssets(); ?>
</head>

<body class="cp-body">
<?php include __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="cp-main" id="cpMain">

    <div class="cp-paybox-wrap">
        <a href="dashboard_customer.php#myOrdersSection" class="cp-link cp-paybox-back">← My orders</a>

        <?php cpFlash(); ?>

        <section class="cp-paybox" aria-labelledby="payboxTitle">
            <div class="cp-paybox-head">
                <div>
                    <h1 class="cp-modal-title" id="payboxTitle">GCash payment</h1>
                    <p class="cp-muted">Review your order before paying.</p>
                </div>
            </div>

            <p class="cp-label cp-paybox-order">
                Order <span class="cp-mono">PO-<?= intval($order['order_id']) ?></span> · <?= cpEscape(date('M j, Y · g:i A', strtotime($order['order_date']))) ?>
            </p>

            <div class="cp-paybox-items">
                <?php foreach ($items as $item): ?>
                    <div class="cp-paybox-item">
                        <span class="cp-paybox-thumb">
                            <?= cpThumb(!empty($item['image']) ? '../../assets/images/parts/' . $item['image'] : '', $item['part_name']) ?>
                        </span>
                        <div class="min-w-0">
                            <span class="cp-cell-title"><?= cpEscape($item['part_name']) ?></span>
                            <span class="cp-cell-sub"><span class="cp-mono"><?= cpMoney($item['unit_price']) ?></span> each · Qty <span class="cp-mono"><?= intval($item['quantity']) ?></span></span>
                        </div>
                        <strong class="cp-mono"><?= cpMoney(floatval($item['unit_price']) * intval($item['quantity'])) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>

            <dl class="cp-paybox-rows">
                <div><dt>Payment</dt><dd><?= cpEscape($order['payment_method']) ?></dd></div>
                <?php if ($pickup !== ''): ?>
                    <div><dt>Pickup</dt><dd><?= cpEscape($pickup) ?></dd></div>
                <?php endif; ?>
                <div><dt>Order total</dt><dd class="cp-mono"><?= cpMoney($total) ?></dd></div>
                <div><dt>Balance at pickup</dt><dd class="cp-mono"><?= cpMoney($balance) ?></dd></div>
            </dl>

            <div class="cp-paybox-total">
                <span>Pay now with GCash</span>
                <strong class="cp-mono"><?= cpMoney($payNow) ?></strong>
            </div>

            <?php if ($onlineAvailable): ?>
                <form method="POST" action="../../controllers/PaymentController.php" class="m-0">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="pay">
                    <input type="hidden" name="order_id" value="<?= intval($order['order_id']) ?>">
                    <button type="submit" class="cp-btn cp-btn-olive cp-btn-block">Continue to GCash →</button>
                </form>
            <?php else: ?>
                <p class="cp-hint">Online GCash payment is unavailable right now. Please contact the shop.</p>
            <?php endif; ?>

            <a href="dashboard_customer.php#myOrdersSection" class="cp-link cp-paybox-later">Pay later</a>
        </section>
    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
