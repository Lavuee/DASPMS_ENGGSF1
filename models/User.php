<?php
class User {
    private $conn;
    private $table_name = "user";

    public $user_id;
    public $first_name;
    public $middle_name;
    public $last_name;
    public $username;
    public $role;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function readAll() {
        // Archived accounts included; the Staff Accounts page splits them into Active / Deactivated / Archived
        $query = "SELECT u.user_id, u.first_name, u.middle_name, u.last_name, u.username, u.role, u.is_active, u.created_at,
                         u.archived_at, TRIM(CONCAT_WS(' ', ab.first_name, ab.last_name)) AS archived_by_name
                  FROM " . $this->table_name . " u
                  LEFT JOIN " . $this->table_name . " ab ON ab.user_id = u.archived_by
                  WHERE u.role IN ('Owner', 'Cashier', 'Head Mechanic')
                  ORDER BY u.role ASC, u.last_name ASC";

        $stmt = $this->conn->prepare($query);
        $stmt->execute();

        return $stmt;
    }

    /*
        Creates a staff account. Staff log in with a username (no email), so the
        account is created already verified; email verification applies to customers only.
    */
    public function create($raw_password) {
        if ($this->usernameExists($this->username)) {
            return false;
        }

        $query = "INSERT INTO " . $this->table_name . " 
                  (first_name, middle_name, last_name, username, password_hash, role, is_active, is_verified, verification_token) 
                  VALUES 
                  (:first_name, :middle_name, :last_name, :username, :password_hash, :role, 1, 1, NULL)";

        $stmt = $this->conn->prepare($query);

        $this->first_name = htmlspecialchars(strip_tags(trim($this->first_name)));
        $this->middle_name = htmlspecialchars(strip_tags(trim($this->middle_name ?? '')));
        $this->last_name = htmlspecialchars(strip_tags(trim($this->last_name)));
        $this->username = htmlspecialchars(strip_tags(trim($this->username)));
        $this->role = htmlspecialchars(strip_tags(trim($this->role)));

        $hashed_password = password_hash($raw_password, PASSWORD_DEFAULT);

        $stmt->bindParam(":first_name", $this->first_name);
        $stmt->bindParam(":middle_name", $this->middle_name);
        $stmt->bindParam(":last_name", $this->last_name);
        $stmt->bindParam(":username", $this->username);
        $stmt->bindParam(":password_hash", $hashed_password);
        $stmt->bindParam(":role", $this->role);

        return $stmt->execute();
    }

    public function update() {
        if ($this->usernameExists($this->username, $this->user_id)) {
            return false;
        }

        $query = "UPDATE " . $this->table_name . "
                  SET 
                    first_name = :first_name,
                    middle_name = :middle_name,
                    last_name = :last_name,
                    username = :username,
                    role = :role
                  WHERE user_id = :user_id
                    AND role IN ('Cashier', 'Head Mechanic')";

        $stmt = $this->conn->prepare($query);

        $this->first_name = htmlspecialchars(strip_tags(trim($this->first_name)));
        $this->middle_name = htmlspecialchars(strip_tags(trim($this->middle_name ?? '')));
        $this->last_name = htmlspecialchars(strip_tags(trim($this->last_name)));
        $this->username = htmlspecialchars(strip_tags(trim($this->username)));
        $this->role = htmlspecialchars(strip_tags(trim($this->role)));
        $this->user_id = intval($this->user_id);

        $stmt->bindParam(":first_name", $this->first_name);
        $stmt->bindParam(":middle_name", $this->middle_name);
        $stmt->bindParam(":last_name", $this->last_name);
        $stmt->bindParam(":username", $this->username);
        $stmt->bindParam(":role", $this->role);
        $stmt->bindParam(":user_id", $this->user_id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function deactivate() {
        $query = "UPDATE " . $this->table_name . "
                  SET is_active = 0
                  WHERE user_id = :user_id
                    AND role IN ('Cashier', 'Head Mechanic')";

        $stmt = $this->conn->prepare($query);
        $this->user_id = intval($this->user_id);

        $stmt->bindParam(":user_id", $this->user_id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function reactivate() {
        // An archived account must be restored first
        $query = "UPDATE " . $this->table_name . "
                  SET is_active = 1
                  WHERE user_id = :user_id
                    AND role IN ('Cashier', 'Head Mechanic')
                    AND archived_at IS NULL";

        $stmt = $this->conn->prepare($query);
        $this->user_id = intval($this->user_id);

        $stmt->bindParam(":user_id", $this->user_id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    /*
        SRS 3.2 Archive Account (UC13): hides a deactivated staff account and keeps it from ever logging in.
        Its name stays on old job orders, invoices, payments and the activity log.
        Never the Owner, never the person doing it. Throws Exception with a message for the Owner.
    */
    public function archive($userId, $byUserId) {
        $userId = intval($userId);
        $byUserId = intval($byUserId);

        if ($userId === $byUserId) {
            throw new Exception("You cannot archive your own account.");
        }

        $this->conn->beginTransaction();

        try {
            $account = $this->lockStaffAccount($userId);

            if ($account['role'] === 'Owner') {
                throw new Exception("The Owner account cannot be archived.");
            }

            if (intval($account['is_active']) === 1) {
                throw new Exception("Deactivate this account first, then archive it.");
            }

            if (!empty($account['archived_at'])) {
                throw new Exception("This account is already archived.");
            }

            $this->conn->prepare("UPDATE " . $this->table_name . " SET archived_at = NOW(), archived_by = ? WHERE user_id = ?")
                ->execute([$byUserId, $userId]);

            $this->conn->commit();
        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    // Brings an archived account back to the Deactivated list; the Owner reactivates it separately.
    public function restore($userId) {
        $userId = intval($userId);

        $this->conn->beginTransaction();

        try {
            $account = $this->lockStaffAccount($userId);

            if (empty($account['archived_at'])) {
                throw new Exception("This account is not archived.");
            }

            $this->conn->prepare("UPDATE " . $this->table_name . " SET archived_at = NULL, archived_by = NULL WHERE user_id = ?")
                ->execute([$userId]);

            $this->conn->commit();
        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    private function lockStaffAccount($userId) {
        $stmt = $this->conn->prepare("
            SELECT user_id, role, is_active, archived_at
            FROM " . $this->table_name . "
            WHERE user_id = ? AND role IN ('Owner', 'Cashier', 'Head Mechanic')
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([intval($userId)]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$account) {
            throw new Exception("Staff account not found.");
        }

        return $account;
    }

    public function usernameExists($username, $excludeUserId = null) {
        $query = "SELECT user_id
                  FROM " . $this->table_name . "
                  WHERE username = :username";

        if ($excludeUserId !== null) {
            $query .= " AND user_id != :exclude_user_id";
        }

        $query .= " LIMIT 1";

        $stmt = $this->conn->prepare($query);
        $cleanUsername = htmlspecialchars(strip_tags(trim($username)));

        $stmt->bindParam(":username", $cleanUsername);

        if ($excludeUserId !== null) {
            $excludeUserId = intval($excludeUserId);
            $stmt->bindParam(":exclude_user_id", $excludeUserId, PDO::PARAM_INT);
        }

        $stmt->execute();

        return $stmt->rowCount() > 0;
    }
}
?>