<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$espece_id = intval($_GET['espece_id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM especes WHERE id = ?');
$stmt->execute([$espece_id]);
$espece = $stmt->fetch();

if (!$espece) {
    $_SESSION['error'] = 'Espèce introuvable.';
    header('Location: ' . BASE_URL . '/modules/especes/index.php');
    exit();
}

$page_title = 'Gestion : ' . $espece['nom'];

try {
    $stmt = $pdo->prepare('SELECT * FROM lots WHERE espece_id = ? ORDER BY date_debut DESC');
    $stmt->execute([$espece_id]);
    $lots = $stmt->fetchAll();
} catch (Exception $e) {
    $lots = [];
    $error = "Erreur lors de la récupération des lots: " . $e->getMessage();
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo htmlspecialchars($espece['icone'] . ' ' . $espece['nom']); ?></h2>
            <p class="card-subtitle">Gérez vos lots de <?php echo htmlspecialchars($espece['unite_animal']); ?>s et suivez leur croissance</p>
        </div>
        <div style="display:flex;gap:10px;">
            <a href="<?php echo BASE_URL; ?>/modules/alimentation/index.php?espece_id=<?php echo $espece_id; ?>" class="btn btn-secondary">
                <i class="fas fa-drumstick-bite"></i> Alimentation
            </a>
            <a href="<?php echo BASE_URL; ?>/modules/alimentation/rapports.php?espece_id=<?php echo $espece_id; ?>" class="btn btn-secondary">
                <i class="fas fa-file-pdf"></i> Rapports
            </a>
            <button class="btn btn-primary" onclick="openAddLotModal()">
                <i class="fas fa-plus"></i> Ajouter un Lot
            </button>
        </div>
    </div>

    <?php if (!empty($error)): ?>
        <div style="background-color:#fee2e2;color:#991b1b;padding:12px 16px;border-radius:6px;margin-bottom:16px;">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Nom du Lot</th>
                    <th>Quantité Initiale</th>
                    <th>Date de Début</th>
                    <th>Statut</th>
                    <th>Poids Moyen Final</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($lots)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 30px;">
                            <i class="fas fa-inbox" style="font-size: 32px; color: #d1d5db; margin-bottom: 10px;"></i>
                            <p style="color: #6b7280;">Aucun lot enregistré</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($lots as $lot): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($lot['nom_lot']); ?></td>
                            <td><?php echo number_format($lot['quantite_initiale']); ?></td>
                            <td><?php echo date('d/m/Y', strtotime($lot['date_debut'])); ?></td>
                            <td>
                                <span style="padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; 
                                    <?php echo $lot['statut'] === 'en_cours' ? 'background-color: #d1fae5; color: #065f46;' : 'background-color: #fee2e2; color: #7f1d1d;'; ?>">
                                    <?php echo $lot['statut'] === 'en_cours' ? 'En cours' : 'Terminé'; ?>
                                </span>
                            </td>
                            <td><?php echo $lot['poids_moyen_final'] ? number_format($lot['poids_moyen_final'], 2) . ' kg' : '-'; ?></td>
                            <td>
                                <a href="view_lot.php?id=<?php echo $lot['id']; ?>" class="btn btn-small btn-info">
                                    <i class="fas fa-eye"></i> Voir
                                </a>
                                <a href="edit_lot.php?id=<?php echo $lot['id']; ?>" class="btn btn-small btn-secondary">
                                    <i class="fas fa-edit"></i> Éditer
                                </a>
                                <?php if (isAdmin()): ?>
                                <button class="btn btn-small btn-danger" onclick="deleteLot(<?php echo $lot['id']; ?>)">
                                    <i class="fas fa-trash"></i> Supprimer
                                </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- STATISTIQUES -->
<div class="grid grid-3" style="margin-top: 30px;">
    <div class="stat-box success">
        <div class="stat-label">Total Lots Actifs</div>
        <div class="stat-value"><?php echo count(array_filter($lots, fn($l) => $l['statut'] === 'en_cours')); ?></div>
    </div>

    <div class="stat-box">
        <div class="stat-label">Total <?php echo htmlspecialchars(ucfirst($espece['unite_animal'])); ?>s</div>
        <div class="stat-value"><?php echo number_format(array_sum(array_column($lots, 'quantite_initiale'))); ?></div>
    </div>

    <div class="stat-box warning">
        <div class="stat-label">Lots Terminés</div>
        <div class="stat-value"><?php echo count(array_filter($lots, fn($l) => $l['statut'] === 'termine')); ?></div>
    </div>
</div>

<!-- MODAL AJOUTER LOT -->
<div id="addLotModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
    <div class="card" style="width: 90%; max-width: 500px;">
        <div class="card-header">
            <h3 class="card-title">Ajouter un Nouveau Lot</h3>
        </div>

        <form id="addLotForm" method="POST" action="add_lot.php">
            <input type="hidden" name="espece_id" value="<?php echo $espece_id; ?>">
            <div class="form-group">
                <label for="nom_lot">Nom du Lot</label>
                <input type="text" id="nom_lot" name="nom_lot" placeholder="Ex: Lot 01 - Juin 2024" required>
            </div>

            <div class="form-group">
                <label for="quantite_initiale">Quantité Initiale (<?php echo htmlspecialchars($espece['unite_animal']); ?>s)</label>
                <input type="number" id="quantite_initiale" name="quantite_initiale" required min="1" placeholder="Nombre d'animaux" oninput="calcCoutAchat()">
            </div>

            <div class="form-group">
                <label for="prix_achat_unitaire">Prix d'Achat par <?php echo htmlspecialchars(ucfirst($espece['unite_animal'])); ?> (FCFA)</label>
                <input type="number" id="prix_achat_unitaire" name="prix_achat_unitaire" min="0" step="1" placeholder="Ex: 500" oninput="calcCoutAchat()">
                <small id="cout_achat_preview" style="color:#6b7280; margin-top:4px; display:block;"></small>
            </div>

            <div class="form-group">
                <label for="date_debut">Date de Début</label>
                <input type="date" id="date_debut" name="date_debut" required>
            </div>

            <div class="form-group">
                <label for="notes">Notes (optionnel)</label>
                <textarea id="notes" name="notes" placeholder="Observations initiales..."></textarea>
            </div>

            <div style="display: flex; gap: 10px;">
                <button type="submit" class="btn btn-primary" style="flex: 1;">
                    <i class="fas fa-save"></i> Enregistrer
                </button>
                <button type="button" class="btn btn-secondary" style="flex: 1;" onclick="closeAddLotModal()">
                    <i class="fas fa-times"></i> Annuler
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    const CSRF = '<?php echo csrfToken(); ?>';

    function calcCoutAchat() {
        const qty = parseInt(document.getElementById('quantite_initiale').value) || 0;
        const prix = parseFloat(document.getElementById('prix_achat_unitaire').value) || 0;
        const preview = document.getElementById('cout_achat_preview');
        if (qty > 0 && prix > 0) {
            preview.textContent = '→ Coût total achat : ' + (qty * prix).toLocaleString('fr-FR') + ' FCFA';
        } else {
            preview.textContent = '';
        }
    }

    function openAddLotModal() {
        document.getElementById('addLotModal').style.display = 'flex';
    }

    function closeAddLotModal() {
        document.getElementById('addLotModal').style.display = 'none';
    }

    function deleteLot(id) {
        if (confirm('Êtes-vous sûr de vouloir supprimer ce lot ? Cette action est irréversible.')) {
            window.location.href = 'delete_lot.php?id=' + id + '&csrf=' + CSRF;
        }
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
