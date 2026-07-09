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

$id     = intval($_GET['id']     ?? 0);
$lot_id = intval($_GET['lot_id'] ?? 0);

if ($id > 0 && $lot_id > 0) {
    try {
        // Vérifier que le suivi appartient bien au lot indiqué (évite IDOR)
        $stmt = $pdo->prepare('DELETE FROM suivi_quotidien WHERE id = ? AND lot_id = ?');
        $stmt->execute([$id, $lot_id]);
        if ($stmt->rowCount() > 0) {
            $_SESSION['success'] = 'Suivi supprimé avec succès.';
        } else {
            $_SESSION['error'] = 'Suivi introuvable ou non autorisé.';
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Erreur lors de la suppression : ' . $e->getMessage();
    }
}

header('Location: view_lot.php?id=' . $lot_id);
exit();
