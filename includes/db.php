<?php
/**
 * AdMindAI - Database Connection (PDO)
 * Uses prepared statements to prevent SQL injection.
 */

require_once __DIR__ . '/../config/config.php';

function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ];
    if (defined('DB_SSL') && DB_SSL) {
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Log real error, show generic to user
        error_log('[AdMindAI DB Error] ' . $e->getMessage());
        die(json_encode(['error' => 'Database connection failed. Please try again later.']));
    }

    return $pdo;
}

/**
 * Quick query helper with prepared statements
 * Usage: dbQuery("SELECT * FROM users WHERE id = ?", [$id])
 */
function dbQuery(string $sql, array $params = []): \PDOStatement {
    $stmt = getDB()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function dbFetch(string $sql, array $params = []): ?array {
    return dbQuery($sql, $params)->fetch() ?: null;
}

function dbFetchAll(string $sql, array $params = []): array {
    return dbQuery($sql, $params)->fetchAll();
}

function dbInsert(string $table, array $data): int {
    $cols   = implode(', ', array_keys($data));
    $places = implode(', ', array_fill(0, count($data), '?'));
    $sql    = "INSERT INTO `{$table}` ({$cols}) VALUES ({$places})";
    dbQuery($sql, array_values($data));
    return (int) getDB()->lastInsertId();
}

function dbUpdate(string $table, array $data, string $where, array $whereParams = []): int {
    $sets = implode(', ', array_map(fn($k) => "`{$k}` = ?", array_keys($data)));
    $sql  = "UPDATE `{$table}` SET {$sets} WHERE {$where}";
    $stmt = dbQuery($sql, array_merge(array_values($data), $whereParams));
    return $stmt->rowCount();
}
