<?php
/*
    Emails a person when the Owner deactivates or reactivates their DASPMS log in, so the change
    (and the reason) does not come as a surprise at the next log in:
      - staff accounts (views/staff/users.php)
      - customers with an online account, through their customer record (views/staff/customers.php)
    Plain email like the others (services/mailer.php). A failed email never stops the action.
*/

require_once __DIR__ . '/mailer.php';

/*
    Customer record deactivated / reactivated: email the customer if the record has an online
    account. Returns the end of the Owner's success message: " · email sent", " · email not sent",
    or "" for a walk-in customer without an account (nothing to send).
*/
function customerAccountEmailNote(PDO $db, $customerId, $deactivated, $reason = '') {
    $stmt = $db->prepare("SELECT user_id FROM customer WHERE customer_id = ? LIMIT 1");
    $stmt->execute([intval($customerId)]);
    $userId = intval($stmt->fetchColumn());

    if ($userId <= 0) {
        return '';
    }

    return sendAccountStatusEmail($db, $userId, $deactivated, $reason) ? ' · email sent' : ' · email not sent';
}

// $deactivated true = deactivated (with $reason), false = reactivated
function sendAccountStatusEmail(PDO $db, $userId, $deactivated, $reason = '') {
    $stmt = $db->prepare("SELECT first_name, username, email, role FROM user WHERE user_id = ? LIMIT 1");
    $stmt->execute([intval($userId)]);
    $person = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$person || !filter_var((string) $person['email'], FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $isCustomer = $person['role'] === 'Customer';
    $account = $isCustomer ? 'customer account' : 'staff account';
    $name = trim((string) $person['first_name']) !== '' ? $person['first_name'] : $person['username'];
    $body = emailParagraph('Hi ' . mailEscape($name) . ',');

    if ($deactivated) {
        $subject = "Your DASPMS account has been deactivated - Norily's Repair Shop";
        $body .= emailParagraph("The Owner of Norily&#039;s Vehicle Repair Shop deactivated your DASPMS {$account}, so you can no longer log in.")
            . emailDetails([
                'Reason' => mailEscape($reason !== '' ? $reason : 'Not given'),
                'Date' => mailEscape(date('F j, Y')),
            ])
            . ($isCustomer ? emailParagraph('Your repair and order history is kept by the shop.') : '')
            . emailParagraph($isCustomer
                ? 'If you think this is a mistake or have questions, please contact Norily&#039;s Vehicle Repair Shop.'
                : 'If you think this is a mistake or have questions, please talk to the shop Owner.');
    } else {
        $subject = "Your DASPMS account is active again - Norily's Repair Shop";
        $body .= emailParagraph("Your DASPMS {$account} was reactivated. You can log in again with your usual " . ($isCustomer ? 'email' : 'username') . ' and password.')
            . emailParagraph(renderEmailLink('Log in to DASPMS', appBaseUrl() . '/views/auth/login.php'));
    }

    $body .= '<p style="margin:0;">Thank you,<br>Norily&#039;s Vehicle Repair Shop</p>';

    $sent = sendHtmlMail($person['email'], $subject, renderEmailLayout($body));

    if (!$sent) {
        error_log("DASPMS MAIL FAILED: account status email to {$person['email']}. Error: " . mailLastError());
    }

    return $sent;
}
