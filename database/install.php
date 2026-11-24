<?php
/**
 * AdMindAI - One-Click Database Installer
 * Creates the database tables and seeds the Admin account with a real bcrypt hash.
 * Delete or restrict access to this file after installation in production.
 */
require_once __DIR__ . '/../config/config.php';

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET),
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $sql = file_get_contents(__DIR__ . '/schema.sql');
    $pdo->exec($sql);

    // Ensure admin user has the exact bcrypt hash for 'Admin@123456'
    $pdo->exec('USE `' . DB_NAME . '`');
    $adminHash = password_hash('Admin@123456', PASSWORD_BCRYPT, ['cost' => 12]);
    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
    $stmt->execute([$adminHash, 'admin@admindai.com']);

    echo "<h2>AdMindAI Database Installed Successfully!</h2>";
    echo "<p>Admin login: <strong>admin@admindai.com</strong> / <strong>Admin@123456</strong></p>";
    echo "<p><a href='../auth/login.php'>Go to Sign In &rarr;</a></p>";
} catch (PDOException $e) {
    echo "<h3>Installation Error</h3><pre>" . htmlspecialchars($e->getMessage()) . "</pre>";
}
