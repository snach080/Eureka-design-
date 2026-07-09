<?php
$page_title = 'Modifier un Achat';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$achat_id  = intval($_GET['id'] ?? 0);
$espece_id = intval($_GET['espece_id'] ?? $_POST['espece_id'] ?? 0);

if ($achat_id <= 0) {
    header('Location: index.php' . ($espece_id > 0 ? '?espece_id=' . $espece_id : ''));
    exit();
}

try {
    // On ne récupère l'achat que s'il appartient bien à l'espèce sélectionnée (isolation stricte)
    $stmt = $pdo->prepare('SELECT aa.*, l.espece_id AS lot_espece_id
                            FROM aliments_achats aa
                            JOIN lots l ON aa.lot_id = l.id
                            WHERE aa.id = ?');
    $stmt->execute([$achat_id]);
    $achat = $stmt->fetch();

    if (!$achat || ($espece_id > 0 && (int) $achat['lot_espece_id'] !== $espece_id)) {
        header('Location: index.php' . ($espece_id > 0 ? '?espece_id=' . $espece_id : ''));
        exit();
    }

    if ($espece_id <= 0) {
        $espece_id = (int) $achat['lot_espece_id'];
    }

    $stmt = $pdo->prepare('SELECT * FROM especes WHERE id = ?');
    $stmt->execute([$espece_id]);
    $espece = $stmt->fetch();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $lot_id = intval($_POST['lot_id'] ?? 0);
        $aliment_id = intval($_POST['aliment_id'] ?? 0);
        $quantite = floatval($_POST['quantite'] ?? 0);
        $prix_unitaire = floatval($_POST['prix_unitaire'] ?? 0);
        $date_achat = trim($_POST['date_achat'] ?? '');
        $fournisseur = trim($_POST['fournisseur'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        // Vérifier que le nouveau lot choisi appartient bien à la même espèce
        $stmt = $pdo->prepare('SELECT espece_id FROM lots WHERE id = ?');
        $stmt->execute([$lot_id]);
        $lot_espece_id = (int) $stmt->fetchColumn();

        if ($lot_id <= 0 || $aliment_id <= 0 || $quantite <= 0 || $prix_unitaire < 0 || empty($date_achat)) {
            $error = 'Veuillez remplir tous les champs obligatoires correctement.';
        } elseif ($lot_espece_id !== $espece_id) {
            $error = 'Le lot sélectionné n\'appartient pas à cette espèce.';
        } else {
            $cout_total = $quantite * $prix_unitaire;

            $stmt = $pdo->prepare('UPDATE aliments_achats SET lot_id = ?, aliment_id = ?, quantite = ?, prix_unitaire = ?, 
                                  cout_total = ?, date_achat = ?, fournisseur = ?, notes = ? WHERE id = ?');
            $stmt->execute([$lot_id, $aliment_id, $quantite, $prix_unitaire, $cout_total, $date_achat, $fournisseur, $notes, $achat_id]);

            $_SESSION['success'] = 'Achat modifié avec succès.';
            header('Location: index.php?espece_id=' . $espece_id);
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
        <h2 class="card-title">Modifier l'Achat — <?php echo htmlspecialchars($espece['nom'] ?? ''); ?></h2>
    </div>

    <?php if (isset($error)): ?>
        <div style="background-color: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px;">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="espece_id" value="<?php echo $espece_id; ?>">
        <div class="form-group">
            <label for="lot_id">Lot *</label>
            <select id="lot_id" name="lot_id" required>
                <option value="">-- Sélectionner un lot --</option>
                <?php
                try {
                    // Uniquement les lots de la même espèce (isolation stricte)
                    $stmt = $pdo->prepare("SELECT id, nom_lot FROM lots WHERE espece_id = ? ORDER BY nom_lot");
                    $stmt->execute([$espece_id]);
                    foreach ($stmt->fetchAll() as $lot) {
                        $selected = ($lot['id'] == $achat['lot_id']) ? 'selected' : '';
                        echo '<option value="' . $lot['id'] . '" ' . $selected . '>' . htmlspecialchars($lot['nom_lot']) . '</option>';
                    }
                } catch (Exception $e) {}
                ?>
            </select>
        </div>

        <div class="form-group">
            <label for="aliment_id">Type d'Aliment *</label>
            <select id="aliment_id" name="aliment_id" required>
                <option value="">-- Sélectionner un aliment --</option>
                <?php
                try {
                    $stmt = $pdo->query('SELECT id, nom_aliment FROM aliments_types ORDER BY nom_aliment');
                    foreach ($stmt->fetchAll() as $aliment) {
                        $selected = $aliment['id'] == $achat['aliment_id'] ? 'selected' : '';
                        echo '<option value="' . $aliment['id'] . '" ' . $selected . '>' . htmlspecialchars($aliment['nom_aliment']) . '</option>';
                    }
                } catch (Exception $e) {}
                ?>
            </select>
        </div>

        <div class="form-group">
            <label for="quantite">Quantité (kg) *</label>
            <input type="number" id="quantite" name="quantite" step="0.01" min="0.01" value="<?php echo $achat['quantite']; ?>" required>
        </div>

        <div class="form-group">
            <label for="prix_unitaire">Prix Unitaire (FCFA) *</label>
            <input type="number" id="prix_unitaire" name="prix_unitaire" step="0.01" min="0" value="<?php echo $achat['prix_unitaire']; ?>" required>
        </div>

        <div class="form-group">
            <label for="date_achat">Date d'Achat *</label>
            <input type="date" id="date_achat" name="date_achat" value="<?php echo $achat['date_achat']; ?>" required>
        </div>

        <div class="form-group">
            <label for="fournisseur">Fournisseur (optionnel)</label>
            <input type="text" id="fournisseur" name="fournisseur" value="<?php echo htmlspecialchars($achat['fournisseur'] ?? ''); ?>">
        </div>

        <div class="form-group">
            <label for="notes">Notes (optionnel)</label>
            <textarea id="notes" name="notes"><?php echo htmlspecialchars($achat['notes'] ?? ''); ?></textarea>
        </div>

        <div style="display: flex; gap: 10px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">
                <i class="fas fa-save"></i> Enregistrer les Modifications
            </button>
            <a href="index.php?espece_id=<?php echo $espece_id; ?>" class="btn btn-secondary" style="flex: 1; text-align: center;">
                <i class="fas fa-times"></i> Annuler
            </a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
