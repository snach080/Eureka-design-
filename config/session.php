<?php
// Configuration de sécurité de la session
if (session_status() === PHP_SESSION_NONE) {
    // Paramètres de sécurité pour les cookies de session
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    
    session_start();
}

// Définir l'URL de base du projet automatiquement (fonctionne quel que soit
// le nom du dossier : LTARG, LTARG_merged, etc.)
if (!defined('BASE_URL')) {
    // Chemin du dossier racine du projet sur le disque (le dossier qui contient /config)
    $projectRoot = dirname(__DIR__);
    // Racine du serveur web (ex: C:/xampp/htdocs)
    $documentRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/');
    $projectRoot  = str_replace('\\', '/', $projectRoot);

    // On déduit le sous-chemin entre la racine web et la racine du projet
    $basePath = str_replace($documentRoot, '', $projectRoot);
    $basePath = '/' . trim($basePath, '/');

    define('BASE_URL', $basePath === '/' ? '' : $basePath);
}

// Générer un token CSRF s'il n'existe pas encore
if (empty($_SESSION['csrf_token'])) {
    try {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } catch (Exception $e) {
        // Fallback si random_bytes échoue
        $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32));
    }
}

function checkLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit();
    }
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function csrfToken() {
    return htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');
}

function verifyCsrf($token) {
    return !empty($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

// Tronque une chaîne à une largeur donnée en ajoutant un suffixe (ex: '...').
// Équivalent portable de mb_strimwidth() qui ne dépend pas de l'extension
// mbstring (pas toujours activée sur tous les hébergements).
function strimw($string, $width, $suffix = '...') {
    $string = (string) $string;
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($string, 0, $width, $suffix);
    }
    if (strlen($string) <= $width) {
        return $string;
    }
    $cut = max(0, $width - strlen($suffix));
    return substr($string, 0, $cut) . $suffix;
}

// Fonction pour afficher les icônes Font Awesome de manière sécurisée
function getEspeceIcon($iconClass) {
    // Valider que c'est une classe Font Awesome valide
    if (!preg_match('/^fa-[a-z0-9-]+$/', $iconClass)) {
        return 'fa-paw'; // Fallback
    }
    return htmlspecialchars($iconClass, ENT_QUOTES, 'UTF-8');
}
?>
