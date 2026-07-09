<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$espece_id        = intval($_GET['espece_id'] ?? 0);
$preselect_lot_id = intval($_GET['lot_id'] ?? 0);

// Si on arrive avec un lot_id mais sans espece_id, on retrouve l'espèce du lot
if ($espece_id <= 0 && $preselect_lot_id > 0) {
    $stmt = $pdo->prepare('SELECT espece_id FROM lots WHERE id = ?');
    $stmt->execute([$preselect_lot_id]);
    $espece_id = (int) $stmt->fetchColumn();
}

// ─── Aucune espèce sélectionnée : afficher le sélecteur d'espèce ───────────
if ($espece_id <= 0) {
    $page_title = "Gestion de l'Alimentation";
    try {
        $especes = $pdo->query('SELECT * FROM especes ORDER BY nom ASC')->fetchAll();
    } catch (Exception $e) {
        $especes = [];
    }
    require_once __DIR__ . '/../../includes/header.php';
    ?>
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Gestion de l'Alimentation</h2>
                <p class="card-subtitle">Chaque espèce est gérée séparément. Choisissez une espèce pour continuer.</p>
            </div>
        </div>
        <div class="grid grid-3">
            <?php if (empty($especes)): ?>
                <p style="color:#6b7280;padding:20px;">Aucune espèce enregistrée. <a href="<?php echo BASE_URL; ?>/modules/especes/index.php">Créez-en une</a>.</p>
            <?php endif; ?>
            <?php foreach ($especes as $esp): ?>
                <a href="<?php echo BASE_URL; ?>/modules/alimentation/index.php?espece_id=<?php echo $esp['id']; ?>"
                   class="card" style="margin:0;display:flex;align-items:center;gap:14px;text-decoration:none;color:inherit;">
                    <div style="font-size:36px;line-height:1;"><?php echo htmlspecialchars($esp['icone']); ?></div>
                    <div>
                        <div style="font-weight:700;font-size:16px;"><?php echo htmlspecialchars($esp['nom']); ?></div>
                        <div style="font-size:12px;color:#6b7280;">Gérer l'alimentation de cette espèce</div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/../../includes/footer.php';
    exit();
}

// ─── Vérifier que l'espèce existe ──────────────────────────────────────────
$stmt = $pdo->prepare('SELECT * FROM especes WHERE id = ?');
$stmt->execute([$espece_id]);
$espece = $stmt->fetch();

if (!$espece) {
    $_SESSION['error'] = 'Espèce introuvable.';
    header('Location: ' . BASE_URL . '/modules/especes/index.php');
    exit();
}

$page_title = "Alimentation : " . $espece['nom'];

// Récupérer les achats d'aliments — STRICTEMENT limités à cette espèce
try {
    $stmt = $pdo->prepare("SELECT aa.*, at.nom_aliment, l.nom_lot
                        FROM aliments_achats aa
                        JOIN aliments_types at ON aa.aliment_id = at.id
                        JOIN lots l ON aa.lot_id = l.id
                        WHERE l.espece_id = ?
                        ORDER BY aa.date_achat DESC LIMIT 100");
    $stmt->execute([$espece_id]);
    $achats = $stmt->fetchAll();

    // Récupérer les statistiques (mois en cours, pour cette espèce uniquement)
    $stmt = $pdo->prepare("SELECT
        COUNT(*) as total_achats,
        SUM(aa.cout_total) as total_depenses,
        COUNT(DISTINCT aa.aliment_id) as total_aliments,
        COUNT(DISTINCT aa.lot_id) as total_lots
        FROM aliments_achats aa
        JOIN lots l ON aa.lot_id = l.id
        WHERE l.espece_id = ? AND MONTH(aa.date_achat) = MONTH(NOW()) AND YEAR(aa.date_achat) = YEAR(NOW())");
    $stmt->execute([$espece_id]);
    $stats = $stmt->fetch();

    // Lots actifs de cette espèce uniquement, pour le formulaire
    $stmt = $pdo->prepare("SELECT id, nom_lot FROM lots
                          WHERE espece_id = ? AND statut = 'en_cours' ORDER BY nom_lot");
    $stmt->execute([$espece_id]);
    $lots_actifs = $stmt->fetchAll();

} catch (Exception $e) {
    $achats = [];
    $stats = ['total_achats' => 0, 'total_depenses' => 0, 'total_aliments' => 0, 'total_lots' => 0];
    $lots_actifs = [];
    $error = $e->getMessage();
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?php echo htmlspecialchars($espece['icone'] . ' Alimentation — ' . $espece['nom']); ?></h2>
            <p class="card-subtitle">Achats d'aliments et dépenses pour cette espèce uniquement</p>
        </div>
        <div style="display:flex;gap:10px;">
            <a href="<?php echo BASE_URL; ?>/modules/alimentation/rapports.php?espece_id=<?php echo $espece_id; ?>" class="btn btn-secondary">
                <i class="fas fa-file-pdf"></i> Rapports
            </a>
            <button class="btn btn-primary" onclick="openAddAchatModal()">
                <i class="fas fa-plus"></i> Enregistrer un Achat
            </button>
        </div>
    </div>

    <!-- STATISTIQUES ALIMENTATION -->
    <div class="grid grid-4" style="margin-bottom: 20px;">
        <div class="stat-box success">
            <div class="stat-label">Total Achats (Mois)</div>
            <div class="stat-value"><?php echo number_format($stats['total_achats']); ?></div>
        </div>

        <div class="stat-box">
            <div class="stat-label">Dépenses (Mois)</div>
            <div class="stat-value"><?php echo number_format($stats['total_depenses'] ?? 0, 0); ?> FCFA</div>
        </div>

        <div class="stat-box">
            <div class="stat-label">Types d'Aliments</div>
            <div class="stat-value"><?php echo number_format($stats['total_aliments']); ?></div>
        </div>

        <div class="stat-box warning">
            <div class="stat-label">Lots Actifs</div>
            <div class="stat-value"><?php echo number_format($stats['total_lots']); ?></div>
        </div>
    </div>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Aliment</th>
                    <th>Lot</th>
                    <th>Quantité</th>
                    <th>Prix Unitaire</th>
                    <th>Coût Total</th>
                    <th>Fournisseur</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($achats)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; padding: 30px;">
                            <i class="fas fa-inbox" style="font-size: 32px; color: #d1d5db; margin-bottom: 10px;"></i>
                            <p style="color: #6b7280;">Aucun achat d'aliment enregistré pour cette espèce</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($achats as $achat): ?>
                        <tr>
                            <td><?php echo date('d/m/Y', strtotime($achat['date_achat'])); ?></td>
                            <td><?php echo htmlspecialchars($achat['nom_aliment']); ?></td>
                            <td><?php echo htmlspecialchars($achat['nom_lot']); ?></td>
                            <td><?php echo number_format($achat['quantite'], 2); ?></td>
                            <td><?php echo number_format($achat['prix_unitaire'], 0); ?> FCFA</td>
                            <td><strong><?php echo number_format($achat['cout_total'], 0); ?> FCFA</strong></td>
                            <td><?php echo htmlspecialchars($achat['fournisseur'] ?? '-'); ?></td>
                            <td>
                                <button class="btn btn-small btn-secondary" onclick="editAchat(<?php echo $achat['id']; ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-small btn-danger" onclick="deleteAchat(<?php echo $achat['id']; ?>, <?php echo $achat['lot_id']; ?>)">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL AJOUTER ACHAT -->
<div id="addAchatModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center; overflow-y: auto;">
    <div class="card" style="width: 90%; max-width: 600px; margin: 30px auto;">
        <div class="card-header">
            <h3 class="card-title">Enregistrer un Achat d'Aliment — <?php echo htmlspecialchars($espece['nom']); ?></h3>
        </div>

        <form id="addAchatForm" method="POST" action="add_achat.php">
            <input type="hidden" name="espece_id" value="<?php echo $espece_id; ?>">

            <div class="form-group">
                <label for="lot_id">Lot *</label>
                <select id="lot_id" name="lot_id" required>
                    <option value="">-- Sélectionner un lot --</option>
                    <?php foreach ($lots_actifs as $lot): ?>
                        <option value="<?php echo $lot['id']; ?>" <?php echo ($lot['id'] == $preselect_lot_id) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($lot['nom_lot']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (empty($lots_actifs)): ?>
                    <small style="color:#b45309;">Aucun lot actif pour cette espèce. <a href="<?php echo BASE_URL; ?>/modules/elevage/index.php?espece_id=<?php echo $espece_id; ?>">Créer un lot</a>.</small>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="aliment_id">Type d'Aliment *</label>
                <select id="aliment_id" name="aliment_id" required>
                    <option value="">-- Sélectionner un aliment --</option>
                    <?php
                    try {
                        $stmt = $pdo->query('SELECT id, nom_aliment FROM aliments_types ORDER BY nom_aliment');
                        foreach ($stmt->fetchAll() as $aliment) {
                            echo '<option value="' . $aliment['id'] . '">' . htmlspecialchars($aliment['nom_aliment']) . '</option>';
                        }
                    } catch (Exception $e) {}
                    ?>
                </select>
            </div>

            <div class="form-group">
                <label for="quantite">Quantité (kg) *</label>
                <input type="number" id="quantite" name="quantite" step="0.01" min="0.01" required>
            </div>

            <div class="form-group">
                <label for="prix_unitaire">Prix Unitaire (FCFA) *</label>
                <input type="number" id="prix_unitaire" name="prix_unitaire" step="0.01" min="0" required>
            </div>

            <div class="form-group">
                <label for="date_achat">Date d'Achat *</label>
                <input type="date" id="date_achat" name="date_achat" required>
            </div>

            <div class="form-group">
                <label for="fournisseur">Fournisseur (optionnel)</label>
                <input type="text" id="fournisseur" name="fournisseur" placeholder="Nom du fournisseur">
            </div>

            <div class="form-group">
                <label for="notes">Notes (optionnel)</label>
                <textarea id="notes" name="notes" placeholder="Observations..."></textarea>
            </div>

            <div style="display: flex; gap: 10px;">
                <button type="submit" class="btn btn-primary" style="flex: 1;">
                    <i class="fas fa-save"></i> Enregistrer
                </button>
                <button type="button" class="btn btn-secondary" style="flex: 1;" onclick="closeAddAchatModal()">
                    <i class="fas fa-times"></i> Annuler
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    const CSRF = '<?php echo csrfToken(); ?>';
    const ESPECE_ID = <?php echo (int) $espece_id; ?>;

    function openAddAchatModal() {
        document.getElementById('addAchatModal').style.display = 'flex';
    }

    function closeAddAchatModal() {
        document.getElementById('addAchatModal').style.display = 'none';
    }

    function editAchat(id) {
        window.location.href = 'edit_achat.php?id=' + id + '&espece_id=' + ESPECE_ID;
    }

    function deleteAchat(id, lotId) {
        if (confirm('Êtes-vous sûr de vouloir supprimer cet achat ?')) {
            window.location.href = 'delete_achat.php?id=' + id + '&lot_id=' + lotId + '&espece_id=' + ESPECE_ID + '&csrf=' + CSRF;
        }
    }

    // Si on arrive depuis "Ajouter un Aliment" sur la fiche d'un lot, on ouvre directement le formulaire
    <?php if ($preselect_lot_id > 0): ?>
    openAddAchatModal();
    <?php endif; ?>
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
