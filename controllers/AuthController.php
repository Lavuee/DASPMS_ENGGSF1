<?php
require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../services/passwords.php';
require_once __DIR__ . '/../services/rate_limit.php';
require_once __DIR__ . '/../services/email_verification.php';
require_once __DIR__ . '/../services/password_reset.php';
require_once __DIR__ . '/../services/cart_store.php';

// Login throttling: per account+IP, and a looser per-IP limit.
const LOGIN_MAX_ATTEMPTS = 3; // SRS UC01: lock the account after 3 failed attempts
const LOGIN_IP_MAX_ATTEMPTS = 30;
const LOGIN_WINDOW_SECONDS = 900;
const LOGIN_LOCK_SECONDS = 900;

// Email-sending actions (reset/resend/register) per IP and per address.
const EMAIL_ACTION_MAX_ATTEMPTS = 5;
const EMAIL_ACTION_WINDOW_SECONDS = 3600;
// "Send a new code": per-IP limit is higher so testing many accounts on one computer works (per email stays 5)
const RESEND_IP_MAX_ATTEMPTS = 20;
// Seconds between two "Send a new code" requests in the same session
const RESEND_COOLDOWN_SECONDS = 60;

// Wrong verification codes allowed per address and per IP before a 15-minute lock.
const VERIFY_CODE_MAX_ATTEMPTS = 5;
const VERIFY_CODE_IP_MAX_ATTEMPTS = 20;
const VERIFY_CODE_WINDOW_SECONDS = 900;

function cleanInput($value) {
    return trim((string)($value ?? ''));
}

function redirectTo($path, $messageKey = null, $message = null) {
    if ($messageKey !== null) {
        $_SESSION[$messageKey] = $message;
    }

    header("Location: " . $path);
    exit;
}

/*
    Applies the per-IP and per-address limits for actions that send email.
    Returns false when the caller should stop (limit reached).
*/
function allowEmailAction(PDO $db, $scope, $email, $ipMax = EMAIL_ACTION_MAX_ATTEMPTS) {
    $limits = [
        [rateLimitKey($scope . '_ip', clientIp()), $ipMax],
        [rateLimitKey($scope . '_email', $email), EMAIL_ACTION_MAX_ATTEMPTS],
    ];

    foreach ($limits as [$key, $max]) {
        if (isRateLimited($db, $key, $max, EMAIL_ACTION_WINDOW_SECONDS)) {
            return false;
        }
    }

    foreach ($limits as [$key, $max]) {
        recordRateLimitAttempt($db, $key, $max, EMAIL_ACTION_WINDOW_SECONDS, EMAIL_ACTION_WINDOW_SECONDS);
    }

    return true;
}

// Mail failures go to logs/mail_errors.log (the logs folder is blocked from the web by .htaccess)
function logMailFailure($context) {
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $context . ' | ' . (function_exists('mailLastError') ? mailLastError() : '') . PHP_EOL;
    @file_put_contents(__DIR__ . '/../logs/mail_errors.log', $line, FILE_APPEND | LOCK_EX);
}

function ensureCustomerProfile($db, $user) {
    if (($user['role'] ?? '') !== 'Customer') {
        return null;
    }

    $userId = intval($user['user_id']);
    $firstName = cleanInput($user['first_name'] ?? '');
    $lastName = cleanInput($user['last_name'] ?? '');
    $email = cleanInput($user['email'] ?? '');

    $stmtCustomer = $db->prepare("
        SELECT customer_id
        FROM customer
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmtCustomer->execute([$userId]);
    $customerId = $stmtCustomer->fetchColumn();

    if ($customerId) {
        return intval($customerId);
    }

    /*
        If a customer profile already exists with the same email but is not linked
        to a user account yet, link it instead of creating a duplicate customer.
    */
    if ($email !== '') {
        $stmtExistingCustomer = $db->prepare("
            SELECT customer_id
            FROM customer
            WHERE email = ?
              AND (user_id IS NULL OR user_id = 0)
            LIMIT 1
        ");
        $stmtExistingCustomer->execute([$email]);
        $existingCustomerId = $stmtExistingCustomer->fetchColumn();

        if ($existingCustomerId) {
            $stmtLink = $db->prepare("
                UPDATE customer
                SET user_id = ?,
                    first_name = COALESCE(NULLIF(first_name, ''), ?),
                    last_name = COALESCE(NULLIF(last_name, ''), ?),
                    status = 'Active'
                WHERE customer_id = ?
            ");
            $stmtLink->execute([
                $userId,
                $firstName,
                $lastName,
                intval($existingCustomerId)
            ]);

            return intval($existingCustomerId);
        }
    }

    /*
        Fallback for old Customer user accounts that do not have a customer profile.
        This prevents 'Customer profile not found' after login.
    */
    $stmtCreateCustomer = $db->prepare("
        INSERT INTO customer (
            user_id, first_name, middle_name, last_name, email,
            contact_number, address, status, created_at
        ) VALUES (?, ?, NULL, ?, ?, '', 'no address provided', 'Active', NOW())
    ");

    $stmtCreateCustomer->execute([
        $userId,
        $firstName,
        $lastName,
        $email
    ]);

    return intval($db->lastInsertId());
}

/* =========================
   ACTIONS
========================= */

function handleLogin(PDO $db) {
    $login_id = cleanInput($_POST['login_id'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($login_id === '' || $password === '') {
        throw new Exception("Please enter your username/email and password.");
    }

    $accountKey = rateLimitKey('login', $login_id . '|' . clientIp());
    $ipKey = rateLimitKey('login_ip', clientIp());

    if (
        isRateLimited($db, $accountKey, LOGIN_MAX_ATTEMPTS, LOGIN_WINDOW_SECONDS) ||
        isRateLimited($db, $ipKey, LOGIN_IP_MAX_ATTEMPTS, LOGIN_WINDOW_SECONDS)
    ) {
        throw new Exception("Too many failed login attempts. Please wait 15 minutes and try again.");
    }

    $stmt = $db->prepare("
        SELECT *
        FROM user
        WHERE username = :id OR email = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $login_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        $passwordOk = verifyAndUpgradePassword($db, $user, $password);
    } else {
        simulatePasswordCheck($password);
        $passwordOk = false;
    }

    // Right password but the Owner deactivated or archived the account (or the customer record):
    // say so plainly (they also got an email with the reason). Only shown with the correct
    // password, so it reveals nothing to others.
    if ($user && $passwordOk && (intval($user['is_active']) !== 1 || !empty($user['archived_at'])
            || ($user['role'] === 'Customer' && customerRecordIsInactive($db, $user['user_id'])))) {
        throw new Exception(ACCOUNT_DEACTIVATED_MESSAGE);
    }

    // An archived account (SRS UC13) is treated like a deactivated one: it never logs in
    if (!$user || intval($user['is_active']) !== 1 || !empty($user['archived_at']) || !$passwordOk) {
        recordRateLimitAttempt($db, $accountKey, LOGIN_MAX_ATTEMPTS, LOGIN_WINDOW_SECONDS, LOGIN_LOCK_SECONDS);
        recordRateLimitAttempt($db, $ipKey, LOGIN_IP_MAX_ATTEMPTS, LOGIN_WINDOW_SECONDS, LOGIN_LOCK_SECONDS);
        throw new Exception("Invalid username/email or password.");
    }

    clearRateLimit($db, $accountKey);

    if (requiresEmailVerification($user)) {
        $_SESSION['show_resend_verification'] = true;
        $_SESSION['verify_email'] = $user['email'];
        $_SESSION['verify_owner'] = strtolower($user['email']); // proved with the password
        throw new Exception("Your email is not verified yet. Please use the link or code we emailed you, or request a new one.");
    }

    $customerId = null;

    if ($user['role'] === 'Customer') {
        $customerId = ensureCustomerProfile($db, $user);

        if (!$customerId) {
            throw new Exception("Unable to prepare customer profile. Please contact the shop.");
        }
    }

    $db->prepare("UPDATE user SET last_login_at = NOW() WHERE user_id = ?")->execute([intval($user['user_id'])]);

    loginUser($user, $customerId);

    // Bring back the cart this customer had before logging out.
    if ($customerId) {
        cartRestoreFromDb($db, $customerId);
    }

    redirectTo("../views/" . dashboardForRole($user['role']));
}

function handleRegister(PDO $db) {
    $first_name = cleanInput($_POST['first_name'] ?? '');
    $last_name = cleanInput($_POST['last_name'] ?? '');
    $email = strtolower(cleanInput($_POST['email'] ?? ''));
    $phone = cleanInput($_POST['phone'] ?? '');
    $rawPassword = (string)($_POST['password'] ?? '');

    if ($first_name === '' || $last_name === '' || $email === '' || $phone === '' || $rawPassword === '') {
        throw new Exception("Please complete all required fields.");
    }

    if (mb_strlen($first_name) > 20 || mb_strlen($last_name) > 20) {
        throw new Exception("First and last name must be 20 characters or fewer.");
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        throw new Exception("Please enter a valid email address.");
    }

    if (!preg_match('/^09\d{9}$/', $phone)) {
        // Shown under the phone field on the sign up form (views/auth/login.php), not only as the banner
        $_SESSION['register_field_errors'] = ['phone' => "Incorrect contact number. Use 11 digits starting with 09."];
        throw new Exception("Incorrect contact number. Use 11 digits starting with 09.");
    }

    $policyError = passwordPolicyError($rawPassword);

    if ($policyError !== null) {
        throw new Exception($policyError);
    }

    if (!allowEmailAction($db, 'register', $email)) {
        throw new Exception("Too many registration attempts. Please try again later.");
    }

    $checkUser = $db->prepare("SELECT user_id FROM user WHERE username = ? OR email = ? LIMIT 1");
    $checkUser->execute([$email, $email]);

    if ($checkUser->fetch()) {
        throw new Exception("An account with this email already exists.");
    }

    $checkCustomer = $db->prepare("SELECT customer_id FROM customer WHERE contact_number = ? LIMIT 1");
    $checkCustomer->execute([$phone]);

    if ($checkCustomer->fetch()) {
        throw new Exception("A customer record with this phone number already exists. Please contact the shop for account linking.");
    }

    $db->beginTransaction();

    $stmtUser = $db->prepare("
        INSERT INTO user (
            username, password_hash, first_name, last_name, email,
            role, is_active, is_verified
        ) VALUES (?, ?, ?, ?, ?, 'Customer', 1, 0)
    ");
    $stmtUser->execute([$email, hashPassword($rawPassword), $first_name, $last_name, $email]);

    $user_id = $db->lastInsertId();

    $stmtCust = $db->prepare("
        INSERT INTO customer (
            user_id, first_name, middle_name, last_name, email,
            contact_number, address, status, created_at
        ) VALUES (?, ?, NULL, ?, ?, ?, 'no address provided', 'Active', NOW())
    ");
    $stmtCust->execute([$user_id, $first_name, $last_name, $email, $phone]);

    $verification = issueVerificationToken($db, $user_id);

    $db->commit();

    $_SESSION['verify_email'] = $email;
    $_SESSION['verify_owner'] = $email; // the person who just signed up

    if (sendVerificationEmail($email, $first_name, $verification)) {
        redirectTo("../views/auth/verify_code.php", 'success_message', "Account created! We emailed a 6-digit code to $email. Enter it below, or click the link in the email.");
    }

    redirectTo("../views/auth/verify_code.php", 'error_message', "Account created, but we could not send the verification email. Please use \"Send a new code\" below.");
}

function handleResendVerification(PDO $db) {
    $email = strtolower(cleanInput($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        redirectTo("../views/auth/resend_verification.php", 'error_message', "Please enter a valid email address.");
    }

    // Already verified (e.g. with the link in another tab): say so plainly. Only for the person who
    // signed up or logged in with this email, so nobody can use it to test other addresses.
    if ($email === ($_SESSION['verify_owner'] ?? '') && emailIsVerified($db, $email)) {
        unset($_SESSION['verify_email']);
        redirectTo("../views/auth/login.php", 'success_message', "Your email is already verified. You can log in now.");
    }

    $_SESSION['verify_email'] = $email;

    // 60-second cooldown between requests (the page also counts it down)
    $lastResend = intval($_SESSION['resend_at'] ?? 0);
    if ($lastResend > 0 && time() - $lastResend < RESEND_COOLDOWN_SECONDS) {
        redirectTo("../views/auth/verify_code.php", 'error_message', "Please wait a minute before asking for another code.");
    }

    if (!allowEmailAction($db, 'resend', $email, RESEND_IP_MAX_ATTEMPTS)) {
        redirectTo("../views/auth/verify_code.php", 'error_message', "Too many codes requested. Please wait a few minutes and try again.");
    }

    $result = resendVerificationEmail($db, $email);

    if ($result === 'send_failed') {
        logMailFailure("Resend verification code to $email failed");
        redirectTo("../views/auth/verify_code.php", 'error_message', "We could not send the email right now. Please try again.");
    }

    // 'sent' or 'no_account': the same neutral message, so nobody can test which emails have accounts
    $_SESSION['resend_at'] = time();
    redirectTo("../views/auth/verify_code.php", 'success_message', "If that email belongs to an unverified account, a new code and link have been sent. Codes from earlier emails no longer work.");
}

function handleVerifyCode(PDO $db) {
    $email = strtolower(cleanInput($_POST['email'] ?? ''));
    if ($email === '') {
        $email = strtolower((string)($_SESSION['verify_email'] ?? ''));
    }
    $code = preg_replace('/\D/', '', (string)($_POST['code'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        redirectTo("../views/auth/resend_verification.php", 'error_message', "Your session ended. Enter your email to get a new code.");
    }

    $_SESSION['verify_email'] = $email;

    if (strlen($code) !== 6) {
        redirectTo("../views/auth/verify_code.php", 'error_message', "Please enter the 6-digit code from the email.");
    }

    // Per address and per IP, so the 1,000,000 possible codes cannot be guessed.
    $keys = [rateLimitKey('verify_code_email', $email), rateLimitKey('verify_code_ip', clientIp())];
    $limits = [[VERIFY_CODE_MAX_ATTEMPTS, VERIFY_CODE_WINDOW_SECONDS], [VERIFY_CODE_IP_MAX_ATTEMPTS, VERIFY_CODE_WINDOW_SECONDS]];

    foreach ($keys as $i => $key) {
        if (isRateLimited($db, $key, $limits[$i][0], $limits[$i][1])) {
            redirectTo("../views/auth/verify_code.php", 'error_message', "Too many incorrect codes. Please wait 15 minutes and try again.");
        }
    }

    if (verifyEmailCode($db, $email, $code)) {
        clearRateLimit($db, $keys[0]);
        unset($_SESSION['verify_email']);
        redirectTo("../views/auth/login.php", 'success_message', "Your email has been verified! You can now log in.");
    }

    // The code no longer works because the account was already verified (e.g. with the link)
    if ($email === ($_SESSION['verify_owner'] ?? '') && emailIsVerified($db, $email)) {
        unset($_SESSION['verify_email']);
        redirectTo("../views/auth/login.php", 'success_message', "Your email is already verified. You can log in now.");
    }

    foreach ($keys as $i => $key) {
        recordRateLimitAttempt($db, $key, $limits[$i][0], $limits[$i][1], VERIFY_CODE_WINDOW_SECONDS);
    }

    redirectTo("../views/auth/verify_code.php", 'error_message', "That code is incorrect or has expired. Check the latest email, or send a new code.");
}

function emailIsVerified(PDO $db, $email) {
    $stmt = $db->prepare("SELECT is_verified FROM user WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    return intval($stmt->fetchColumn()) === 1;
}

function handleConfirmEmail(PDO $db) {
    $token = cleanInput($_POST['token'] ?? '');

    if (verifyEmailToken($db, $token)) {
        redirectTo("../views/auth/login.php", 'success_message', "Your email has been verified! You can now log in.");
    }

    $_SESSION['show_resend_verification'] = true;
    redirectTo("../views/auth/login.php", 'error_message', "This verification link is invalid or has expired. Please request a new one.");
}

function handleRequestPasswordReset(PDO $db) {
    $email = strtolower(cleanInput($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        redirectTo("../views/auth/forgot_password.php", 'error_message', "Please enter a valid email address.");
    }

    if (allowEmailAction($db, 'reset', $email)) {
        requestPasswordReset($db, $email);
    }

    redirectTo("../views/auth/login.php", 'success_message', "If an account exists for that email, a password reset link has been sent. The link expires in " . PASSWORD_RESET_TTL_MINUTES . " minutes.");
}

function handleResetPassword(PDO $db) {
    $token = cleanInput($_POST['token'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['password_confirm'] ?? '');

    try {
        if (!hash_equals($password, $confirm)) {
            throw new Exception("The passwords do not match.");
        }

        completePasswordReset($db, $token, $password);
    } catch (Exception $e) {
        redirectTo("../views/auth/reset_password.php?token=" . urlencode($token), 'error_message', $e->getMessage());
    }

    // Any session in this browser belongs to the old credentials.
    if (isLoggedIn()) {
        endSessionWithMessage('');
        unset($_SESSION['error_message']);
    }

    redirectTo("../views/auth/login.php", 'success_message', "Your password has been reset. Please log in with your new password.");
}

/* =========================
   ROUTING
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action'])) {
    $db = (new Database())->getConnection();
    $action = $_POST['action'];

    try {
        switch ($action) {
            case 'login':
                handleLogin($db);
                break;
            case 'register':
                handleRegister($db);
                break;
            case 'logout':
                logoutUser();
                session_start();
                redirectTo("../views/auth/login.php", 'success_message', "You have been logged out.");
                break;
            case 'resend_verification':
                handleResendVerification($db);
                break;
            case 'confirm_email':
                handleConfirmEmail($db);
                break;
            case 'verify_code':
                handleVerifyCode($db);
                break;
            case 'request_password_reset':
                handleRequestPasswordReset($db);
                break;
            case 'reset_password':
                handleResetPassword($db);
                break;
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        if ($action === 'register') {
            // Refill the sign up form (never the password) so only the wrong field needs fixing
            $_SESSION['register_old'] = [
                'first_name' => mb_substr(cleanInput($_POST['first_name'] ?? ''), 0, 20),
                'last_name' => mb_substr(cleanInput($_POST['last_name'] ?? ''), 0, 20),
                'email' => mb_substr(cleanInput($_POST['email'] ?? ''), 0, 255),
                'phone' => mb_substr(cleanInput($_POST['phone'] ?? ''), 0, 11),
            ];
            $message = $e instanceof PDOException ? "Registration failed. Please try again." : "Registration failed: " . $e->getMessage();
            redirectTo("../views/auth/register.php", 'error_message', $message);
        }

        if ($e instanceof PDOException) {
            error_log("DASPMS AUTH ERROR: " . $e->getMessage());
            redirectTo("../views/auth/login.php", 'error_message', "Something went wrong. Please try again.");
        }

        redirectTo("../views/auth/login.php", 'error_message', $e->getMessage());
    }
}

header("Location: ../views/auth/login.php");
exit;
