<?php
require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../services/activity_log.php';
require_once __DIR__ . '/../config/Database.php';

requirePermission('suppliers.manage', '../views/auth/login.php');

// Values are stored as plain text and escaped when displayed.
function cleanInput($value) {
    return strip_tags(trim((string)($value ?? '')));
}

// Reads and validates the supplier form fields.
function readSupplierForm() {
    $supplier = [
        'name' => cleanInput($_POST['supplier_name'] ?? ''),
        'contact' => cleanInput($_POST['contact_person'] ?? ''),
        'email' => cleanInput($_POST['email'] ?? ''),
        'phone' => cleanInput($_POST['phone'] ?? ''),
        'address' => cleanInput($_POST['address'] ?? '')
    ];

    if ($supplier['name'] === '' || $supplier['email'] === '') {
        throw new Exception("Supplier Name and Email are required.");
    }

    if (!filter_var($supplier['email'], FILTER_VALIDATE_EMAIL)) {
        throw new Exception("Please enter a valid supplier email address.");
    }

    return $supplier;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action'])) {
    $db = (new Database())->getConnection();

    try {
        if ($_POST['action'] === 'add') {
            $s = readSupplierForm();

            $stmt = $db->prepare("INSERT INTO supplier (supplier_name, contact_person, email, phone, address, is_active) VALUES (?, ?, ?, ?, ?, 1)");
            $stmt->execute([$s['name'], $s['contact'], $s['email'], $s['phone'], $s['address']]);

            $_SESSION['success_message'] = ['Supplier added', html_entity_decode((string) ($s['name']), ENT_QUOTES, 'UTF-8')];
        }

        elseif ($_POST['action'] === 'edit') {
            $id = intval($_POST['supplier_id'] ?? 0);
            $s = readSupplierForm();

            $stmt = $db->prepare("UPDATE supplier SET supplier_name = ?, contact_person = ?, email = ?, phone = ?, address = ? WHERE supplier_id = ?");
            $stmt->execute([$s['name'], $s['contact'], $s['email'], $s['phone'], $s['address'], $id]);

            $_SESSION['success_message'] = ['Supplier updated', html_entity_decode((string) ($s['name']), ENT_QUOTES, 'UTF-8')];
        }

        elseif ($_POST['action'] === 'archive') {
            $id = intval($_POST['supplier_id'] ?? 0);
            $reason = postedStatusReason(false); // optional for suppliers
            $stmt = $db->prepare("UPDATE supplier SET is_active = 0 WHERE supplier_id = ?");
            $stmt->execute([$id]);
            logActivity($db, 'Archived supplier', 'Supplier', $id, activityRef($db, 'Supplier', $id), reasonDetails($reason));
            $_SESSION['success_message'] = ['Supplier archived', html_entity_decode((string) (activityRef($db, 'Supplier', $id)), ENT_QUOTES, 'UTF-8')];
            header("Location: ../views/staff/suppliers.php?view=archived");
            exit;
        }

        // Archived suppliers can come back (same as parts, staff, customers and vehicles)
        elseif ($_POST['action'] === 'restore') {
            $id = intval($_POST['supplier_id'] ?? 0);
            $stmt = $db->prepare("UPDATE supplier SET is_active = 1 WHERE supplier_id = ? AND is_active = 0");
            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                throw new Exception("This supplier is not archived.");
            }

            logActivity($db, 'Restored supplier', 'Supplier', $id, activityRef($db, 'Supplier', $id));
            $_SESSION['success_message'] = ['Supplier restored', html_entity_decode((string) (activityRef($db, 'Supplier', $id)), ENT_QUOTES, 'UTF-8')];
        }

    } catch (Exception $e) {
        $_SESSION['error_message'] = userErrorMessage($e);
    }
}

header("Location: ../views/staff/suppliers.php");
exit;
