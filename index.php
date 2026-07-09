<?php
// Charger la configuration (session_start() est appelé dans session.php)
require_once __DIR__ . '/config/session.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit();
}

// Sinon, rediriger vers la page de connexion
header('Location: ' . BASE_URL . '/auth/login.php');
exit();
?>
