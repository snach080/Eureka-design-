<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$lot_id = intval($_POST['lot_id'] ?? 0);

if (!verifyCsrf($_POST['csrf'] ?? '')) {
    $_SESSION['error'] = 'Action non autorisée.';
    header('Location: view_lot.php?id=' . $lot_id);
    exit();
}

if ($lot_id <= 0) {
    header('Location: ' . BASE_URL . '/modules/especes/index.php');
    exit();
}

try {
    // 1. Récupérer le lot
    $stmt = $pdo->prepare('SELECT * FROM lots WHERE id = ?');
    $stmt->execute([$lot_id]);
    $lot = $stmt->fetch();

    if (!$lot || $lot['statut'] === 'termine') {
        $_SESSION['error'] = 'Ce lot est déjà clôturé ou introuvable.';
        header('Location: view_lot.php?id=' . $lot_id);
        exit();
    }

    // 2. Total dépenses aliments
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(cout_total),0) FROM aliments_achats WHERE lot_id = ?");
    $stmt->execute([$lot_id]);
    $depenses_aliments = floatval($stmt->fetchColumn());

    // 2b. Total dépenses personnalisées
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(cout_total),0) FROM depenses_personnalisees WHERE lot_id = ?");
    $stmt->execute([$lot_id]);
    $depenses_perso = floatval($stmt->fetchColumn());

    // 3. Coût achat des animaux
    $cout_achat = floatval($lot['cout_achat'] ?? 0);

    // 4. Total recettes ventes
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(montant_total),0) FROM ventes WHERE lot_id = ?');
    $stmt->execute([$lot_id]);
    $total_recettes = floatval($stmt->fetchColumn());

    // 5. Calculs
    $total_depenses = $cout_achat + $depenses_aliments + $depenses_perso;
    $benefice_net   = $total_recettes - $total_depenses;
    $resultat       = $benefice_net > 0 ? 'gain' : ($benefice_net < 0 ? 'perte' : 'equilibre');
    $date_fin       = date('Y-m-d');

    // 6. Mise à jour du lot
    $stmt = $pdo->prepare('UPDATE lots SET 
        statut = "termine",
        date_fin = ?,
        total_recettes = ?,
        total_depenses = ?,
        benefice_net = ?,
        resultat = ?
        WHERE id = ?');
    $stmt->execute([$date_fin, $total_recettes, $total_depenses, $benefice_net, $resultat, $lot_id]);

    $emoji = $resultat === 'gain' ? '✅ Bénéfice' : ($resultat === 'perte' ? '❌ Perte' : '➡️ Équilibre');
    $_SESSION['success'] = "Lot clôturé avec succès ! $emoji : " . number_format(abs($benefice_net), 0, ',', ' ') . ' FCFA';

} catch (Exception $e) {
    $_SESSION['error'] = 'Erreur lors de la clôture : ' . $e->getMessage();
}

header('Location: view_lot.php?id=' . $lot_id);
exit();
