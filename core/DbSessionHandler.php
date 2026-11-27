<?php
/*
    Stores PHP sessions in the `sessions` table instead of files.
    Used when SESSION_DRIVER=database (on Vercel, where files are not kept between requests).
*/
class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private $db;

    public function __construct() {
        $this->db = (new Database())->getConnection();
    }

    public function open($path, $name): bool { return true; }
    public function close(): bool { return true; }

    public function read($id): string|false {
        $stmt = $this->db->prepare('SELECT data FROM sessions WHERE id = ?');
        $stmt->execute([$id]);
        return (string)($stmt->fetchColumn() ?: '');
    }

    public function write($id, $data): bool {
        $stmt = $this->db->prepare('REPLACE INTO sessions (id, data, last_activity) VALUES (?, ?, ?)');
        return $stmt->execute([$id, $data, time()]);
    }

    public function destroy($id): bool {
        return $this->db->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
    }

    public function gc($maxLifetime): int|false {
        $stmt = $this->db->prepare('DELETE FROM sessions WHERE last_activity < ?');
        $stmt->execute([time() - $maxLifetime]);
        return $stmt->rowCount();
    }
    // Needed because session.use_strict_mode is on: unknown session ids are rejected.
    public function validateId($id): bool {
        $stmt = $this->db->prepare('SELECT 1 FROM sessions WHERE id = ?');
        $stmt->execute([$id]);
        return (bool)$stmt->fetchColumn();
    }

    public function updateTimestamp($id, $data): bool {
        return $this->db->prepare('UPDATE sessions SET last_activity = ? WHERE id = ?')->execute([time(), $id]);
    }
}