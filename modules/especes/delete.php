<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

if (!isAdmin()) {
    $_SESSION['error'] = 'Action non autorisée.';
    header('Location: index.php');
    exit();
}

$token = $_GET['csrf'] ?? '';
if (!verifyCsrf($token)) {
    $_SESSION['error'] = 'Requête invalide (token CSRF manquant).';
    header('Location: index.php');
    exit();
}

$id = intval($_GET['id'] ?? 0);

if ($id > 0) {
    try {
        // ON DELETE CASCADE sur lots.espece_id supprime automatiquement les lots,
        // qui suppriment eux-mêmes en cascade suivis/ventes/achats/dépenses liés.
        $stmt = $pdo->prepare('DELETE FROM especes WHERE id = ?');
        $stmt->execute([$id]);
        $_SESSION['success'] = 'Espèce supprimée avec succès.';
    } catch (Exception $e) {
        $_SESSION['error'] = 'Erreur lors de la suppression : ' . $e->getMessage();
    }
}

header('Location: index.php');
exit();
