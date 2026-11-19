<?php
require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../services/activity_log.php';

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Vehicle.php';

requireAnyPermission(['vehicles.manage', 'vehicles.own'], '../views/auth/login.php');

$db = (new Database())->getConnection();
$vehicle = new Vehicle($db);

$userRole = $_SESSION['role'] ?? '';
$isOwner = can('vehicles.archive');
$isStaff = can('vehicles.manage');
$isCustomer = can('vehicles.own');

function cleanInput($value) {
    return trim($value ?? '');
}

function redirectToVehicles($statusFilter = null) {
    $url = "../views/staff/vehicles.php";

    if ($statusFilter !== null && $statusFilter !== '') {
        $url .= "?status=" . urlencode($statusFilter);
    }

    header("Location: " . $url);
    exit;
}

function redirectToCustomerDashboard() {
    header("Location: ../views/customer/dashboard_customer.php#myVehiclesSection");
    exit;
}

function getLoggedInCustomerId(PDO $db) {
    $stmt = $db->prepare("SELECT customer_id FROM customer WHERE user_id = ? LIMIT 1");
    $stmt->execute([intval($_SESSION['user_id'] ?? 0)]);
    $customerId = $stmt->fetchColumn();

    if (!$customerId) {
        throw new Exception("Customer profile not found for this account.");
    }

    return intval($customerId);
}

function validateVehicleFields($customer_id, $plate_number, $make, $model, $year, $color) {
    if (intval($customer_id) <= 0) {
        throw new Exception("Please select a valid customer.");
    }

    if ($plate_number === '' || $make === '' || $model === '' || $year === '' || $color === '') {
        throw new Exception("Plate number, make, model, year, and color are required.");
    }

    if (!preg_match('/^[A-Z0-9 -]{3,20}$/i', $plate_number)) {
        throw new Exception("Plate number must be 3 to 20 characters and may contain letters, numbers, spaces, or hyphens only.");
    }

    // 4 digits, 1950 to next year (new models come out early)
    if (!preg_match('/^\d{4}$/', $year) || intval($year) < 1950 || intval($year) > intval(date('Y')) + 1) {
        throw new Exception("Enter a 4-digit year, like 2018.");
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action'])) {
    $action = $_POST['action'];
    $currentFilter = cleanInput($_POST['current_filter'] ?? 'Active');

    try {
        if ($action === 'add_customer_vehicle') {
            if (!$isCustomer) {
                throw new Exception("Only customer accounts can use this action.");
            }

            $customer_id = getLoggedInCustomerId($db);
            $plate_number = cleanInput($_POST['plate_number'] ?? '');
            $make = cleanInput($_POST['make'] ?? '');
            $model = cleanInput($_POST['model'] ?? '');
            $year = cleanInput($_POST['year'] ?? '');
            $color = cleanInput($_POST['color'] ?? '');
            $notes = cleanInput($_POST['notes'] ?? '');

            validateVehicleFields($customer_id, $plate_number, $make, $model, $year, $color);

            $vehicle->customer_id = $customer_id;
            $vehicle->plate_number = $plate_number;
            $vehicle->make = $make;
            $vehicle->model = $model;
            $vehicle->year = $year;
            $vehicle->color = $color;
            $vehicle->notes = $notes;

            if ($vehicle->create()) {
                $_SESSION['success_message'] = ['Vehicle added', html_entity_decode((string) ($plate_number), ENT_QUOTES, 'UTF-8')];
            } else {
                $_SESSION['error_message'] = "A vehicle with this plate number already exists.";
            }

            redirectToCustomerDashboard();
        }

        if ($action === 'update_customer_vehicle') {
            if (!$isCustomer) {
                throw new Exception("Only customer accounts can use this action.");
            }

            $customer_id = getLoggedInCustomerId($db);
            $vehicle_id = intval($_POST['vehicle_id'] ?? 0);
            $plate_number = cleanInput($_POST['plate_number'] ?? '');
            $make = cleanInput($_POST['make'] ?? '');
            $model = cleanInput($_POST['model'] ?? '');
            $year = cleanInput($_POST['year'] ?? '');
            $color = cleanInput($_POST['color'] ?? '');
            $notes = cleanInput($_POST['notes'] ?? '');

            if ($vehicle_id <= 0) {
                throw new Exception("Invalid vehicle record.");
            }

            validateVehicleFields($customer_id, $plate_number, $make, $model, $year, $color);

            $vehicle->vehicle_id = $vehicle_id;
            $vehicle->plate_number = $plate_number;
            $vehicle->make = $make;
            $vehicle->model = $model;
            $vehicle->year = $year;
            $vehicle->color = $color;
            $vehicle->notes = $notes;

            if ($vehicle->updateCustomerOwnedVehicle($customer_id)) {
                $_SESSION['success_message'] = ['Vehicle updated', html_entity_decode((string) ($plate_number), ENT_QUOTES, 'UTF-8')];
            } else {
                $_SESSION['error_message'] = "Unable to update this vehicle. The plate number may already exist or the record does not belong to your account.";
            }

            redirectToCustomerDashboard();
        }

        if ($action === 'add' || $action === 'add_vehicle') {
            if (!$isStaff) {
                throw new Exception("Only the Owner or Cashier can register walk-in/customer vehicles from this page.");
            }

            $customer_id = intval($_POST['customer_id'] ?? 0);
            $plate_number = cleanInput($_POST['plate_number'] ?? '');
            $make = cleanInput($_POST['make'] ?? '');
            $model = cleanInput($_POST['model'] ?? '');
            $year = cleanInput($_POST['year'] ?? '');
            $color = cleanInput($_POST['color'] ?? '');
            $notes = cleanInput($_POST['notes'] ?? '');

            validateVehicleFields($customer_id, $plate_number, $make, $model, $year, $color);

            $vehicle->customer_id = $customer_id;
            $vehicle->plate_number = $plate_number;
            $vehicle->make = $make;
            $vehicle->model = $model;
            $vehicle->year = $year;
            $vehicle->color = $color;
            $vehicle->notes = $notes;

            if ($vehicle->create()) {
                $_SESSION['success_message'] = ['Vehicle registered', html_entity_decode((string) ($plate_number), ENT_QUOTES, 'UTF-8')];
            } else {
                $_SESSION['error_message'] = "A vehicle with this plate number already exists.";
            }

            redirectToVehicles('Active');
        }

        if ($action === 'update_vehicle') {
            if (!$isStaff) {
                throw new Exception("Only the Owner or Cashier can update vehicle records from this page.");
            }

            $vehicle_id = intval($_POST['vehicle_id'] ?? 0);
            $customer_id = intval($_POST['customer_id'] ?? 0);
            $plate_number = cleanInput($_POST['plate_number'] ?? '');
            $make = cleanInput($_POST['make'] ?? '');
            $model = cleanInput($_POST['model'] ?? '');
            $year = cleanInput($_POST['year'] ?? '');
            $color = cleanInput($_POST['color'] ?? '');
            $notes = cleanInput($_POST['notes'] ?? '');

            if ($vehicle_id <= 0) {
                throw new Exception("Invalid vehicle record.");
            }

            validateVehicleFields($customer_id, $plate_number, $make, $model, $year, $color);

            $vehicle->vehicle_id = $vehicle_id;
            $vehicle->customer_id = $customer_id;
            $vehicle->plate_number = $plate_number;
            $vehicle->make = $make;
            $vehicle->model = $model;
            $vehicle->year = $year;
            $vehicle->color = $color;
            $vehicle->notes = $notes;

            if ($vehicle->update()) {
                $_SESSION['success_message'] = ['Vehicle updated', html_entity_decode((string) ($plate_number), ENT_QUOTES, 'UTF-8')];
            } else {
                $_SESSION['error_message'] = "A vehicle with this plate number already exists.";
            }

            redirectToVehicles($currentFilter);
        }

        if ($action === 'deactivate_vehicle') {
            if (!$isOwner) {
                throw new Exception("Only the Owner can deactivate vehicle records.");
            }

            $vehicle->vehicle_id = intval($_POST['vehicle_id'] ?? 0);

            if ($vehicle->vehicle_id <= 0) {
                throw new Exception("Invalid vehicle record.");
            }

            $reason = postedStatusReason(false); // optional for vehicles

            if ($vehicle->deactivate()) {
                logActivity($db, 'Deactivated vehicle', 'Vehicle', $vehicle->vehicle_id, activityRef($db, 'Vehicle', $vehicle->vehicle_id), reasonDetails($reason));
                $_SESSION['success_message'] = ['Vehicle deactivated', html_entity_decode((string) (activityRef($db, 'Vehicle', $vehicle->vehicle_id)), ENT_QUOTES, 'UTF-8')];
            } else {
                $_SESSION['error_message'] = "Failed to deactivate vehicle record.";
            }

            redirectToVehicles($currentFilter);
        }

        if ($action === 'reactivate_vehicle') {
            if (!$isOwner) {
                throw new Exception("Only the Owner can reactivate vehicle records.");
            }

            $vehicle->vehicle_id = intval($_POST['vehicle_id'] ?? 0);

            if ($vehicle->vehicle_id <= 0) {
                throw new Exception("Invalid vehicle record.");
            }

            // From Archived this is "Restore"; from Inactive it is "Reactivate"
            $stmtWas = $db->prepare("SELECT status FROM vehicle WHERE vehicle_id = ?");
            $stmtWas->execute([$vehicle->vehicle_id]);
            $wasArchived = $stmtWas->fetchColumn() === 'Archived';

            if ($vehicle->reactivate()) {
                logActivity($db, 'Reactivated vehicle', 'Vehicle', $vehicle->vehicle_id, activityRef($db, 'Vehicle', $vehicle->vehicle_id));
                $_SESSION['success_message'] = [$wasArchived ? 'Vehicle restored' : 'Vehicle reactivated', html_entity_decode((string) (activityRef($db, 'Vehicle', $vehicle->vehicle_id)), ENT_QUOTES, 'UTF-8')];
            } else {
                $_SESSION['error_message'] = "Failed to reactivate vehicle record.";
            }

            redirectToVehicles($currentFilter);
        }

        if ($action === 'archive_vehicle') {
            if (!$isOwner) {
                throw new Exception("Only the Owner can archive vehicle records.");
            }

            $vehicle->vehicle_id = intval($_POST['vehicle_id'] ?? 0);

            if ($vehicle->vehicle_id <= 0) {
                throw new Exception("Invalid vehicle record.");
            }

            $reason = postedStatusReason(false);

            if ($vehicle->archive()) {
                logActivity($db, 'Archived vehicle', 'Vehicle', $vehicle->vehicle_id, activityRef($db, 'Vehicle', $vehicle->vehicle_id), reasonDetails($reason));
                $_SESSION['success_message'] = ['Vehicle archived', html_entity_decode((string) (activityRef($db, 'Vehicle', $vehicle->vehicle_id)), ENT_QUOTES, 'UTF-8')];
            } else {
                $_SESSION['error_message'] = "Deactivate this vehicle first, then archive it.";
            }

            redirectToVehicles($currentFilter);
        }

    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Plate number may already exist. Please check the selected customer and plate number.";
        $isCustomer ? redirectToCustomerDashboard() : redirectToVehicles($currentFilter);
    } catch (Exception $e) {
        $_SESSION['error_message'] = userErrorMessage($e);
        $isCustomer ? redirectToCustomerDashboard() : redirectToVehicles($currentFilter);
    }
}

$isCustomer ? redirectToCustomerDashboard() : redirectToVehicles('Active');
?>