<?php
require_once __DIR__ . '/app.php';

class Database {
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $dsn = "mysql:host=" . env('DB_HOST', 'localhost')
                . ";port=" . env('DB_PORT', '3306')
                . ";dbname=" . env('DB_NAME', 'daspms')
                . ";charset=utf8mb4";

            $options = [PDO::ATTR_TIMEOUT => 5];

            // Cloud databases (TiDB, Aiven) require an encrypted connection.
            if (filter_var(env('DB_SSL', 'false'), FILTER_VALIDATE_BOOLEAN)) {
                $options[PDO::MYSQL_ATTR_SSL_CA] = env('DB_SSL_CA', '/etc/pki/tls/certs/ca-bundle.crt');
            }

            $this->conn = new PDO($dsn, env('DB_USER', 'root'), (string)env('DB_PASS', ''), $options);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            // Make NOW() match PHP's date()/time() so expiry checks agree.
            $this->conn->exec("SET time_zone = '" . date('P') . "'");
            // Use the same SQL mode as the local XAMPP MariaDB. Cloud MySQL servers (TiDB) default
            // to ONLY_FULL_GROUP_BY + strict mode, which rejects queries that work locally.
            $this->conn->exec("SET SESSION sql_mode = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
        } catch(PDOException $exception) {
            // Log the details for developers; never show connection details to visitors.
            error_log("DASPMS DB CONNECTION ERROR: " . $exception->getMessage());
            http_response_code(500);
            exit("The system is temporarily unavailable. Please try again later.");
        }
        return $this->conn;
    }
}
?>
