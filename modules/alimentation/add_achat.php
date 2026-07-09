<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$espece_id = intval($_POST['espece_id'] ?? $_GET['espece_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $lot_id        = intval($_POST['lot_id']        ?? 0);
        $aliment_id    = intval($_POST['aliment_id']    ?? 0);
        $quantite      = floatval($_POST['quantite']     ?? 0);
        $prix_unitaire = floatval($_POST['prix_unitaire'] ?? 0);
        $date_achat    = trim($_POST['date_achat']      ?? '');
        $fournisseur   = trim($_POST['fournisseur']     ?? '');
        $notes         = trim($_POST['notes']           ?? '');

        if ($lot_id <= 0 || $aliment_id <= 0 || $quantite <= 0 || $prix_unitaire < 0 || empty($date_achat)) {
            throw new Exception('Veuillez remplir tous les champs obligatoires correctement.');
        }

        // Vérifier que le lot appartient bien à l'espèce indiquée (empêche de mélanger les espèces)
        $stmt = $pdo->prepare('SELECT espece_id FROM lots WHERE id = ?');
        $stmt->execute([$lot_id]);
        $lot_espece_id = (int) $stmt->fetchColumn();
        if ($espece_id > 0 && $lot_espece_id !== $espece_id) {
            throw new Exception('Ce lot n\'appartient pas à l\'espèce sélectionnée.');
        }
        if ($espece_id <= 0) {
            $espece_id = $lot_espece_id;
        }

        $cout_total = $quantite * $prix_unitaire;

        $stmt = $pdo->prepare('INSERT INTO aliments_achats (lot_id, aliment_id, quantite, prix_unitaire, cout_total, date_achat, fournisseur, notes) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$lot_id, $aliment_id, $quantite, $prix_unitaire, $cout_total, $date_achat, $fournisseur, $notes]);

        $_SESSION['success'] = 'Achat d\'aliment enregistré avec succès.';
    } catch (Exception $e) {
        $_SESSION['error'] = 'Erreur : ' . $e->getMessage();
    }
}

header('Location: index.php' . ($espece_id > 0 ? '?espece_id=' . $espece_id : ''));
exit();
