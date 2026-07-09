<?php
$page_title = 'Ajouter un Suivi';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$lot_id = intval($_GET['lot_id'] ?? 0);

if ($lot_id <= 0) {
    header('Location: ' . BASE_URL . '/modules/especes/index.php');
    exit();
}

// Vérifier que le lot existe et récupérer l'espèce associée
try {
    $stmt = $pdo->prepare('SELECT l.*, e.nom AS espece_nom, e.unite_animal FROM lots l JOIN especes e ON e.id = l.espece_id WHERE l.id = ?');
    $stmt->execute([$lot_id]);
    $lot = $stmt->fetch();

    if (!$lot) {
        header('Location: ' . BASE_URL . '/modules/especes/index.php');
        exit();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $date_suivi = trim($_POST['date_suivi'] ?? '');
        $quantite_vivante = intval($_POST['quantite_vivante'] ?? 0);
        $quantite_morte = intval($_POST['quantite_morte'] ?? 0);
        $poids_moyen = floatval($_POST['poids_moyen'] ?? 0) ?: null;
        $observations = trim($_POST['observations'] ?? '');

        if (empty($date_suivi) || $quantite_vivante < 0 || $quantite_morte < 0) {
            $error = 'Veuillez remplir tous les champs correctement.';
        } else {
            try {
                // Vérifier si un suivi existe déjà pour cette date
                $check = $pdo->prepare('SELECT id FROM suivi_quotidien WHERE lot_id = ? AND date_suivi = ?');
                $check->execute([$lot_id, $date_suivi]);
                if ($check->fetch()) {
                    $error = 'Un suivi existe déjà pour ce lot à la date du ' . date('d/m/Y', strtotime($date_suivi)) . '. Supprimez-le d\'abord pour le remplacer.';
                } else {
                    $stmt = $pdo->prepare('INSERT INTO suivi_quotidien (lot_id, date_suivi, quantite_vivante, quantite_morte, poids_moyen, observations) 
                                          VALUES (?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$lot_id, $date_suivi, $quantite_vivante, $quantite_morte, $poids_moyen, $observations]);

                    $_SESSION['success'] = 'Suivi quotidien ajouté avec succès.';
                    header('Location: view_lot.php?id=' . $lot_id);
                    exit();
                }
            } catch (Exception $e) {
                $error = 'Erreur lors de l\'ajout du suivi: ' . $e->getMessage();
            }
        }
    }

} catch (Exception $e) {
    $error = $e->getMessage();
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card" style="max-width: 600px; margin: 30px auto;">
    <div class="card-header">
        <h2 class="card-title">Ajouter un Suivi Quotidien</h2>
        <p class="card-subtitle">Lot: <?php echo htmlspecialchars($lot['nom_lot']); ?></p>
    </div>

    <?php if (isset($error)): ?>
        <div style="background-color: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px;">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="date_suivi">Date du Suivi *</label>
            <input type="date" id="date_suivi" name="date_suivi" required>
        </div>

        <div class="form-group">
            <label for="quantite_vivante">Nombre de <?php echo htmlspecialchars(ucfirst($lot['unite_animal'])); ?>s Vivants *</label>
            <input type="number" id="quantite_vivante" name="quantite_vivante" min="0" required>
        </div>

        <div class="form-group">
            <label for="quantite_morte">Nombre de <?php echo htmlspecialchars(ucfirst($lot['unite_animal'])); ?>s Morts *</label>
            <input type="number" id="quantite_morte" name="quantite_morte" min="0" required>
        </div>

        <div class="form-group">
            <label for="poids_moyen">Poids Moyen (kg) (optionnel)</label>
            <input type="number" id="poids_moyen" name="poids_moyen" step="0.01" min="0">
        </div>

        <div class="form-group">
            <label for="observations">Observations (optionnel)</label>
            <textarea id="observations" name="observations" placeholder="Observations sur l'état du lot..."></textarea>
        </div>

        <div style="display: flex; gap: 10px;">
            <button type="submit" class="btn btn-primary" style="flex: 1;">
                <i class="fas fa-save"></i> Enregistrer
            </button>
            <a href="view_lot.php?id=<?php echo $lot_id; ?>" class="btn btn-secondary" style="flex: 1; text-align: center;">
                <i class="fas fa-times"></i> Annuler
            </a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
