<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lot_id        = intval($_POST['lot_id'] ?? 0);
    $nom_depense   = trim($_POST['nom_depense'] ?? '');
    $quantite      = floatval($_POST['quantite'] ?? 1);
    $unite         = trim($_POST['unite'] ?? 'unité');
    $prix_unitaire = floatval($_POST['prix_unitaire'] ?? 0);
    $date_depense  = trim($_POST['date_depense'] ?? '');
    $notes         = trim($_POST['notes'] ?? '');

    if ($lot_id <= 0 || empty($nom_depense) || $quantite <= 0 || $prix_unitaire < 0 || empty($date_depense)) {
        $_SESSION['error'] = 'Veuillez remplir tous les champs obligatoires.';
    } else {
        try {
            $cout_total = $quantite * $prix_unitaire;
            $stmt = $pdo->prepare("INSERT INTO depenses_personnalisees 
                (lot_id, nom_depense, quantite, unite, prix_unitaire, cout_total, date_depense, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$lot_id, $nom_depense, $quantite, $unite, $prix_unitaire, $cout_total, $date_depense, $notes]);
            $_SESSION['success'] = 'Dépense "' . htmlspecialchars($nom_depense) . '" enregistrée avec succès.';
        } catch (Exception $e) {
            $_SESSION['error'] = 'Erreur : ' . $e->getMessage();
        }
    }
}

$lot_id = $_POST['lot_id'] ?? $_GET['lot_id'] ?? 0;
header('Location: view_lot.php?id=' . intval($lot_id));
exit();
