<?php
/*
    "Enter your code" page: has the email being verified in this session been verified yet?
    GET -> JSON { verified: true|false }

    Lets views/auth/verify_code.php notice when the customer clicked the link in the email (often in
    another tab) and take them to log in. It only checks the email of the person who signed up or
    logged in in this session ($_SESSION['verify_owner'], set by AuthController), never an email sent
    in the request, so it cannot be used to test which addresses have accounts.
*/
require_once __DIR__ . '/../core/auth.php';
require_once '../config/Database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$owner = strtolower((string) ($_SESSION['verify_owner'] ?? ''));
$email = strtolower((string) ($_SESSION['verify_email'] ?? ''));

if ($owner === '' || $email !== $owner) {
    echo json_encode(['verified' => false]);
    exit;
}

try {
    $db = (new Database())->getConnection();
    $stmt = $db->prepare("SELECT is_verified FROM user WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $verified = intval($stmt->fetchColumn()) === 1;

    if ($verified) {
        // Verification is finished: the login page shows this once
        unset($_SESSION['verify_email']);
        $_SESSION['success_message'] = "Your email has been verified! You can now log in.";
    }

    echo json_encode(['verified' => $verified]);
} catch (Exception $e) {
    error_log('VerificationStatusController: ' . $e->getMessage());
    echo json_encode(['verified' => false]);
}
