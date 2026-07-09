<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$id     = intval($_GET['id'] ?? 0);
$lot_id = intval($_GET['lot_id'] ?? 0);

if (!verifyCsrf($_GET['csrf'] ?? '')) {
    $_SESSION['error'] = 'Action non autorisée.';
    header('Location: view_lot.php?id=' . $lot_id);
    exit();
}

if ($id > 0) {
    try {
        $stmt = $pdo->prepare("DELETE FROM depenses_personnalisees WHERE id = ? AND lot_id = ?");
        $stmt->execute([$id, $lot_id]);
        $_SESSION['success'] = 'Dépense supprimée.';
    } catch (Exception $e) {
        $_SESSION['error'] = 'Erreur : ' . $e->getMessage();
    }
}

header('Location: view_lot.php?id=' . $lot_id);
exit();
