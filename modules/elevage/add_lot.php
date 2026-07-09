<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $espece_id           = intval($_POST['espece_id'] ?? 0);
    $nom_lot             = trim($_POST['nom_lot'] ?? '');
    $quantite_initiale   = intval($_POST['quantite_initiale'] ?? 0);
    $prix_achat_unitaire = floatval($_POST['prix_achat_unitaire'] ?? 0);
    $date_debut          = trim($_POST['date_debut'] ?? '');
    $notes               = trim($_POST['notes'] ?? '');
    $cout_achat          = $quantite_initiale * $prix_achat_unitaire;

    // Vérifier que l'espèce existe
    $stmt = $pdo->prepare('SELECT id FROM especes WHERE id = ?');
    $stmt->execute([$espece_id]);
    $especeExiste = $stmt->fetch();

    if (!$especeExiste || empty($nom_lot) || $quantite_initiale <= 0 || empty($date_debut)) {
        $_SESSION['error'] = 'Veuillez remplir tous les champs obligatoires correctement.';
    } else {
        try {
            $stmt = $pdo->prepare('INSERT INTO lots (espece_id, nom_lot, quantite_initiale, prix_achat_unitaire, cout_achat, date_debut, notes, statut) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?, "en_cours")');
            $stmt->execute([$espece_id, $nom_lot, $quantite_initiale, $prix_achat_unitaire, $cout_achat, $date_debut, $notes]);
            $_SESSION['success'] = 'Lot ajouté avec succès.';
        } catch (Exception $e) {
            $_SESSION['error'] = 'Erreur lors de l\'ajout du lot : ' . $e->getMessage();
        }
    }

    header('Location: index.php?espece_id=' . $espece_id);
    exit();
}

header('Location: ' . BASE_URL . '/modules/especes/index.php');
exit();
