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

try {
    // On vérifie aussi lot_id pour éviter qu'un lien manipulé supprime la vente d'un autre lot
    $stmt = $pdo->prepare('DELETE FROM ventes WHERE id = ? AND lot_id = ?');
    $stmt->execute([$id, $lot_id]);
    if ($stmt->rowCount() > 0) {
        $_SESSION['success'] = 'Vente supprimée.';
    } else {
        $_SESSION['error'] = 'Vente introuvable ou non autorisée.';
    }
} catch (Exception $e) {
    $_SESSION['error'] = 'Erreur : ' . $e->getMessage();
}

header('Location: view_lot.php?id=' . $lot_id);
exit();
