<?php
require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../services/activity_log.php';

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../services/passwords.php';
require_once __DIR__ . '/../services/account_notice.php';

requirePermission('users.manage', '../views/auth/login.php');

$database = new Database();
$db = $database->getConnection();
$user = new User($db);

function cleanUserInput($value) {
    return trim($value ?? '');
}

function redirectToUsers() {
    header("Location: ../views/staff/users.php");
    exit;
}

function validateStaffFields($firstName, $lastName, $username, $role, $password = null) {
    $allowedRoles = ['Cashier', 'Head Mechanic'];

    if ($firstName === '' || $lastName === '' || $username === '') {
        throw new Exception("First name, last name, and username are required.");
    }

    if (!in_array($role, $allowedRoles)) {
        throw new Exception("Invalid staff role selected.");
    }

    if ($password !== null) {
        $policyError = passwordPolicyError($password);

        if ($policyError !== null) {
            throw new Exception("Temporary password: " . $policyError);
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        if ($action === 'add') {
            $firstName = cleanUserInput($_POST['first_name'] ?? '');
            $middleName = cleanUserInput($_POST['middle_name'] ?? '');
            $lastName = cleanUserInput($_POST['last_name'] ?? '');
            $username = cleanUserInput($_POST['username'] ?? '');
            $role = cleanUserInput($_POST['role'] ?? '');
            $rawPassword = $_POST['password'] ?? '';

            validateStaffFields($firstName, $lastName, $username, $role, $rawPassword);

            $user->first_name = $firstName;
            $user->middle_name = $middleName;
            $user->last_name = $lastName;
            $user->username = $username;
            $user->role = $role;

            if ($user->create($rawPassword)) {
                $_SESSION['success_message'] = ['Staff account created', html_entity_decode((string) ($user->first_name . ' ' . $user->last_name), ENT_QUOTES, 'UTF-8')];
            } else {
                $_SESSION['error_message'] = "Failed to create account. That username might already be taken.";
            }

            redirectToUsers();
        }

        if ($action === 'update') {
            $userId = intval($_POST['user_id'] ?? 0);
            $firstName = cleanUserInput($_POST['first_name'] ?? '');
            $middleName = cleanUserInput($_POST['middle_name'] ?? '');
            $lastName = cleanUserInput($_POST['last_name'] ?? '');
            $username = cleanUserInput($_POST['username'] ?? '');
            $role = cleanUserInput($_POST['role'] ?? '');

            if ($userId <= 0) {
                throw new Exception("Invalid staff account.");
            }

            validateStaffFields($firstName, $lastName, $username, $role);

            $user->user_id = $userId;
            $user->first_name = $firstName;
            $user->middle_name = $middleName;
            $user->last_name = $lastName;
            $user->username = $username;
            $user->role = $role;

            if ($user->update()) {
                $_SESSION['success_message'] = ['Staff account updated', html_entity_decode((string) ($user->first_name . ' ' . $user->last_name), ENT_QUOTES, 'UTF-8')];
            } else {
                $_SESSION['error_message'] = "Failed to update account. Username may already be taken or Owner account cannot be edited.";
            }

            redirectToUsers();
        }

        if ($action === 'deactivate') {
            $userId = intval($_POST['user_id'] ?? 0);

            if ($userId <= 0) {
                throw new Exception("Invalid staff account.");
            }

            $reason = postedStatusReason(true);
            $user->user_id = $userId;

            if ($user->deactivate()) {
                logActivity($db, 'Deactivated staff account', 'Staff account', $userId, activityRef($db, 'Staff account', $userId), reasonDetails($reason));
                // Tell the staff member why, so the change does not surprise them at log in
                $emailed = sendAccountStatusEmail($db, $userId, true, $reason);
                $_SESSION['success_message'] = ['Account deactivated', html_entity_decode((string) (activityRef($db, 'Staff account', $userId)), ENT_QUOTES, 'UTF-8') . ($emailed ? ' · email sent' : ' · email not sent')];
            } else {
                $_SESSION['error_message'] = "Failed to deactivate account. Owner account cannot be deactivated.";
            }

            redirectToUsers();
        }

        if ($action === 'reactivate') {
            $userId = intval($_POST['user_id'] ?? 0);

            if ($userId <= 0) {
                throw new Exception("Invalid staff account.");
            }

            $user->user_id = $userId;

            $archivedStmt = $db->prepare("SELECT archived_at FROM user WHERE user_id = ? LIMIT 1");
            $archivedStmt->execute([$userId]);
            if (!empty($archivedStmt->fetchColumn())) {
                throw new Exception("This account is archived. Restore it first, then reactivate it.");
            }

            if ($user->reactivate()) {
                logActivity($db, 'Reactivated staff account', 'Staff account', $userId, activityRef($db, 'Staff account', $userId));
                $emailed = sendAccountStatusEmail($db, $userId, false);
                $_SESSION['success_message'] = ['Account reactivated', html_entity_decode((string) (activityRef($db, 'Staff account', $userId)), ENT_QUOTES, 'UTF-8') . ($emailed ? ' · email sent' : ' · email not sent')];
            } else {
                $_SESSION['error_message'] = "Failed to reactivate account. Restore an archived account first; the Owner account cannot be modified here.";
            }

            redirectToUsers();
        }

        // SRS 3.2 Archive Account (UC13)
        if ($action === 'archive' || $action === 'restore') {
            $userId = intval($_POST['user_id'] ?? 0);

            if ($userId <= 0) {
                throw new Exception("Invalid staff account.");
            }

            if ($action === 'archive') {
                $reason = postedStatusReason(true);
                $user->archive($userId, intval($_SESSION['user_id'] ?? 0));
                logActivity($db, 'Archived staff account', 'Staff account', $userId, activityRef($db, 'Staff account', $userId), reasonDetails($reason));
                $_SESSION['success_message'] = ['Account archived', html_entity_decode((string) (activityRef($db, 'Staff account', $userId) . ' · can no longer log in'), ENT_QUOTES, 'UTF-8')];
                header("Location: ../views/staff/users.php?view=archived");
            } else {
                $user->restore($userId);
                logActivity($db, 'Restored staff account', 'Staff account', $userId, activityRef($db, 'Staff account', $userId), 'Back in the Deactivated list; reactivate it to allow log in again.');
                $_SESSION['success_message'] = ['Account restored', html_entity_decode((string) (activityRef($db, 'Staff account', $userId) . ' · reactivate it to allow log in'), ENT_QUOTES, 'UTF-8')];
                header("Location: ../views/staff/users.php?view=deactivated");
            }
            exit;
        }

        throw new Exception("Invalid action.");

    } catch (Exception $e) {
        $_SESSION['error_message'] = userErrorMessage($e);
        redirectToUsers();
    }
}

redirectToUsers();
?>