<?php
$page_title = 'Modifier un Lot';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$lot_id = intval($_GET['id'] ?? 0);

if ($lot_id <= 0) {
    header('Location: ' . BASE_URL . '/modules/especes/index.php');
    exit();
}

try {
    $stmt = $pdo->prepare('SELECT l.*, e.nom AS espece_nom, e.unite_animal, e.icone FROM lots l JOIN especes e ON e.id = l.espece_id WHERE l.id = ?');
    $stmt->execute([$lot_id]);
    $lot = $stmt->fetch();

    if (!$lot) {
        header('Location: ' . BASE_URL . '/modules/especes/index.php');
        exit();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $nom_lot = trim($_POST['nom_lot'] ?? '');
        $quantite_initiale = intval($_POST['quantite_initiale'] ?? 0);
        $prix_achat_unitaire = floatval($_POST['prix_achat_unitaire'] ?? 0);
        $cout_achat = $quantite_initiale * $prix_achat_unitaire;
        $date_debut = trim($_POST['date_debut'] ?? '');
        $date_fin = trim($_POST['date_fin'] ?? '') ?: null;
        $statut = $_POST['statut'] ?? 'en_cours';
        $poids_moyen_final = floatval($_POST['poids_moyen_final'] ?? 0) ?: null;
        $notes = trim($_POST['notes'] ?? '');

        if (empty($nom_lot) || $quantite_initiale <= 0 || empty($date_debut)) {
            $error = 'Veuillez remplir tous les champs obligatoires correctement.';
        } else {
            $stmt = $pdo->prepare('UPDATE lots SET nom_lot = ?, quantite_initiale = ?, prix_achat_unitaire = ?, cout_achat = ?, date_debut = ?, 
                                  date_fin = ?, statut = ?, poids_moyen_final = ?, notes = ? WHERE id = ?');
            $stmt->execute([$nom_lot, $quantite_initiale, $prix_achat_unitaire, $cout_achat, $date_debut, $date_fin, $statut, $poids_moyen_final, $notes, $lot_id]);

            $_SESSION['success'] = 'Lot modifié avec succès.';
            header('Location: view_lot.php?id=' . $lot_id);
            exit();
        }
    }

} catch (Exception $e) {
    $error = $e->getMessage();
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card" style="max-width: 600px; margin: 30px auto;">
    <div class="card-header">
        <h2 class="card-title"><?php echo htmlspecialchars($lot['icone']); ?> Modifier le Lot: <?php echo htmlspecialchars($lot['nom_lot']); ?></h2>
    </div>

    <?php if (isset($error)): ?>
        <div style="background-color: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px;">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="nom_lot">Nom du Lot *</label>
            <input type="text" id="nom_lot" name="nom_lot" value="<?php echo htmlspecialchars($lot['nom_lot']); ?>" required>
        </div>

        <div class="form-group">
            <label for="quantite_initiale">Quantité Initiale (<?php echo htmlspecialchars($lot['unite_animal']); ?>s) *</label>
            <input type="number" id="quantite_initiale" name="quantite_initiale" value="<?php echo $lot['quantite_initiale']; ?>" min="1" required oninput="calcCout()">
        </div>

        <div class="form-group">
            <label for="prix_achat_unitaire">Prix d'Achat par <?php echo htmlspecialchars(ucfirst($lot['unite_animal'])); ?> (FCFA)</label>
            <input type="number" id="prix_achat_unitaire" name="prix_achat_unitaire" value="<?php echo $lot['prix_achat_unitaire'] ?? 0; ?>" min="0" step="1" oninput="calcCout()">
            <small id="cout_preview" style="color:#6b7280; margin-top:4px; display:block;"></small>
        </div>

        <div class="form-group">
            <label for="date_debut">Date de Début *</label>
            <input type="date" id="date_debut" name="date_debut" value="<?php echo $lot['date_debut']; ?>" required>
        </div>

        <div class="form-group">
            <label for="date_fin">Date de Fin (optionnel)</label>
            <input type="date" id="date_fin" name="date_fin" value="<?php echo $lot['date_fin'] ?? ''; ?>">
        </div>

        <div class="form-group">
            <label for="statut">Statut *</label>
            <select id="statut" name="statut" required>
                <option value="en_cours" <?php echo $lot['statut'] === 'en_cours' ? 'selected' : ''; ?>>En cours</option>
                <option value="termine" <?php echo $lot['statut'] === 'termine' ? 'selected' : ''; ?>>Terminé</option>
            </select>
        </div>

        <div class="form-group">
            <label for="poids_moyen_final">Poids Moyen Final (kg) (optionnel)</label>
            <input type="number" id="poids_moyen_final" name="poids_moyen_final" step="0.01" value="<?php echo $lot['poids_moyen_final'] ?? ''; ?>">
        </div>

        <div class="form-group">
            <label for="notes">Notes</label>
            <textarea id="notes" name="notes"><?php echo htmlspecialchars($lot['notes'] ?? ''); ?></textarea>
        </div>

        <div style="display: flex; gap: 10px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">
                <i class="fas fa-save"></i> Enregistrer les Modifications
            </button>
            <a href="view_lot.php?id=<?php echo $lot_id; ?>" class="btn btn-secondary" style="flex: 1; text-align: center;">
                <i class="fas fa-times"></i> Annuler
            </a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
<script>
function calcCout() {
    const qty = parseInt(document.getElementById('quantite_initiale').value) || 0;
    const pu  = parseFloat(document.getElementById('prix_achat_unitaire').value) || 0;
    const el  = document.getElementById('cout_preview');
    el.textContent = qty > 0 && pu > 0 ? '→ Coût total : ' + (qty * pu).toLocaleString('fr-FR') + ' FCFA' : '';
}
calcCout();
</script>
