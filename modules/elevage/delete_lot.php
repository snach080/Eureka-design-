<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

if (!isAdmin()) {
    $_SESSION['error'] = 'Action non autorisée.';
    header('Location: ' . BASE_URL . '/modules/especes/index.php');
    exit();
}

$token = $_GET['csrf'] ?? '';
if (!verifyCsrf($token)) {
    $_SESSION['error'] = 'Requête invalide (token CSRF manquant).';
    header('Location: ' . BASE_URL . '/modules/especes/index.php');
    exit();
}

$id = intval($_GET['id'] ?? 0);
$espece_id = 0;

if ($id > 0) {
    try {
        $stmt = $pdo->prepare('SELECT espece_id FROM lots WHERE id = ?');
        $stmt->execute([$id]);
        $espece_id = intval($stmt->fetchColumn());

        // aliments_achats et depenses_personnalisees ont une contrainte
        // ON DELETE CASCADE sur lot_id : elles sont supprimées automatiquement.
        $stmt = $pdo->prepare('DELETE FROM lots WHERE id = ?');
        $stmt->execute([$id]);
        $_SESSION['success'] = 'Lot supprimé avec succès.';
    } catch (Exception $e) {
        $_SESSION['error'] = 'Erreur lors de la suppression du lot : ' . $e->getMessage();
    }
}

header('Location: index.php?espece_id=' . $espece_id);
exit();
