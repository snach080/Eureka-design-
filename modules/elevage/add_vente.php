<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lot_id        = intval($_POST['lot_id'] ?? 0);
    $date_vente    = trim($_POST['date_vente'] ?? '');
    $quantite      = intval($_POST['quantite_vendue'] ?? 0);
    $prix_unitaire = floatval($_POST['prix_unitaire'] ?? 0);
    $acheteur      = trim($_POST['acheteur'] ?? '');
    $notes         = trim($_POST['notes'] ?? '');
    $montant_total = $quantite * $prix_unitaire;

    if ($lot_id <= 0 || empty($date_vente) || $quantite <= 0 || $prix_unitaire <= 0) {
        $_SESSION['error'] = 'Veuillez remplir tous les champs obligatoires.';
    } else {
        try {
            // Vérifier le stock disponible (vivants = initiaux - morts - déjà vendus)
            $stmt = $pdo->prepare('SELECT quantite_initiale FROM lots WHERE id = ?');
            $stmt->execute([$lot_id]);
            $lot = $stmt->fetch();

            $stmt = $pdo->prepare('SELECT COALESCE(SUM(quantite_morte),0) FROM suivi_quotidien WHERE lot_id = ?');
            $stmt->execute([$lot_id]);
            $total_morts = intval($stmt->fetchColumn());

            $stmt = $pdo->prepare('SELECT COALESCE(SUM(quantite_vendue),0) FROM ventes WHERE lot_id = ?');
            $stmt->execute([$lot_id]);
            $total_vendus = intval($stmt->fetchColumn());

            $stock_disponible = max(0, $lot['quantite_initiale'] - $total_morts - $total_vendus);

            if ($quantite > $stock_disponible) {
                $_SESSION['error'] = "Quantité insuffisante : seulement $stock_disponible disponible(s).";
            } else {
                $stmt = $pdo->prepare('INSERT INTO ventes (lot_id, date_vente, quantite_vendue, prix_unitaire, montant_total, acheteur, notes)
                                       VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$lot_id, $date_vente, $quantite, $prix_unitaire, $montant_total, $acheteur, $notes]);
                $_SESSION['success'] = 'Vente enregistrée avec succès.';
            }
        } catch (Exception $e) {
            $_SESSION['error'] = 'Erreur : ' . $e->getMessage();
        }
    }
}

$lot_id = $_POST['lot_id'] ?? $_GET['lot_id'] ?? 0;
header('Location: view_lot.php?id=' . intval($lot_id));
exit();
