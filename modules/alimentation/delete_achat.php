<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$token = $_GET['csrf'] ?? '';
if (!verifyCsrf($token)) {
    $_SESSION['error'] = 'Requête invalide (token CSRF manquant).';
    header('Location: index.php');
    exit();
}

$id        = intval($_GET['id']     ?? 0);
$lot_id    = intval($_GET['lot_id'] ?? 0);
$espece_id = intval($_GET['espece_id'] ?? 0);

if ($id > 0) {
    try {
        // Vérifier que l'achat appartient bien au lot indiqué si fourni (évite IDOR)
        if ($lot_id > 0) {
            $stmt = $pdo->prepare('DELETE FROM aliments_achats WHERE id = ? AND lot_id = ?');
            $stmt->execute([$id, $lot_id]);
        } else {
            $stmt = $pdo->prepare('DELETE FROM aliments_achats WHERE id = ?');
            $stmt->execute([$id]);
        }
        if ($stmt->rowCount() > 0) {
            $_SESSION['success'] = 'Achat supprimé avec succès.';
        } else {
            $_SESSION['error'] = 'Achat introuvable ou non autorisé.';
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Erreur lors de la suppression: ' . $e->getMessage();
    }
}

if ($espece_id > 0) {
    header('Location: index.php?espece_id=' . $espece_id);
} elseif ($lot_id > 0) {
    header('Location: ' . BASE_URL . '/modules/elevage/view_lot.php?id=' . $lot_id);
} else {
    header('Location: index.php');
}
exit();
