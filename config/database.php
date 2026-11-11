
<?php
/**
 * MKU Embu ICT Support System
 * MySQL Database Connection
 */

// Database configuration
$host = 'localhost';
$dbname = 'mku_embu_ict';
$username = 'root';
$password = ''; // Default XAMPP password is blank

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {
    // Log the technical error; show a generic message to visitors.
    error_log("Database connection failed: " . $e->getMessage());

    exit("The system is temporarily unable to connect to the database.");
}
