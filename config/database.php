<?php
// Configuration de la base de données
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'ltarg');

// Configuration des erreurs PHP
if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'development'); // 'development' ou 'production'
}

// Activer le rapport d'erreurs en développement
if (ENVIRONMENT === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
}

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5
        ]
    );
} catch (PDOException $e) {
    if (ENVIRONMENT === 'development') {
        die("Erreur de connexion à la base de données : " . $e->getMessage());
    } else {
        error_log("Database connection error: " . $e->getMessage());
        die("Une erreur s'est produite lors de la connexion à la base de données. Veuillez réessayer plus tard.");
    }
}
?>
