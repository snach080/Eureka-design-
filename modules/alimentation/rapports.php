<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$espece_id = intval($_GET['espece_id'] ?? 0);

// ─── Aucune espèce sélectionnée : afficher le sélecteur d'espèce ───────────
if ($espece_id <= 0) {
    $page_title = 'Rapports de Dépenses';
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
                <h2 class="card-title">Rapports de Dépenses</h2>
                <p class="card-subtitle">Les rapports sont générés par espèce. Choisissez une espèce pour continuer.</p>
            </div>
        </div>
        <div class="grid grid-3">
            <?php if (empty($especes)): ?>
                <p style="color:#6b7280;padding:20px;">Aucune espèce enregistrée. <a href="<?php echo BASE_URL; ?>/modules/especes/index.php">Créez-en une</a>.</p>
            <?php endif; ?>
            <?php foreach ($especes as $esp): ?>
                <a href="<?php echo BASE_URL; ?>/modules/alimentation/rapports.php?espece_id=<?php echo $esp['id']; ?>"
                   class="card" style="margin:0;display:flex;align-items:center;gap:14px;text-decoration:none;color:inherit;">
                    <div style="font-size:36px;line-height:1;"><?php echo htmlspecialchars($esp['icone']); ?></div>
                    <div>
                        <div style="font-weight:700;font-size:16px;"><?php echo htmlspecialchars($esp['nom']); ?></div>
                        <div style="font-size:12px;color:#6b7280;">Voir le rapport de cette espèce</div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/../../includes/footer.php';
    exit();
}

$stmt = $pdo->prepare('SELECT * FROM especes WHERE id = ?');
$stmt->execute([$espece_id]);
$espece = $stmt->fetch();

if (!$espece) {
    $_SESSION['error'] = 'Espèce introuvable.';
    header('Location: ' . BASE_URL . '/modules/especes/index.php');
    exit();
}

$page_title = 'Rapports : ' . $espece['nom'];

// Récupérer les paramètres de filtrage
$filter_lot_id = intval($_GET['lot_filter'] ?? 0);
$date_debut = $_GET['date_debut'] ?? '';
$date_fin = $_GET['date_fin'] ?? '';

// Construire la requête avec les filtres — toujours restreinte à l'espèce sélectionnée
$query = "SELECT aa.*, at.nom_aliment, l.nom_lot
          FROM aliments_achats aa 
          JOIN aliments_types at ON aa.aliment_id = at.id 
          JOIN lots l ON aa.lot_id = l.id
          WHERE l.espece_id = ?";
$params = [$espece_id];

if ($filter_lot_id > 0) {
    $query .= ' AND aa.lot_id = ?';
    $params[] = $filter_lot_id;
}

if (!empty($date_debut)) {
    $query .= ' AND aa.date_achat >= ?';
    $params[] = $date_debut;
}

if (!empty($date_fin)) {
    $query .= ' AND aa.date_achat <= ?';
    $params[] = $date_fin;
}

$query .= ' ORDER BY aa.date_achat DESC';

try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $achats = $stmt->fetchAll();

    // Calculer les totaux
    $total_general = array_sum(array_column($achats, 'cout_total'));

    // Grouper par aliment
    $par_aliment = [];
    foreach ($achats as $achat) {
        if (!isset($par_aliment[$achat['nom_aliment']])) {
            $par_aliment[$achat['nom_aliment']] = 0;
        }
        $par_aliment[$achat['nom_aliment']] += $achat['cout_total'];
    }

    // Grouper par lot (cette espèce uniquement)
    $par_lot = [];
    foreach ($achats as $achat) {
        $label = $achat['nom_lot'];
        if (!isset($par_lot[$label])) {
            $par_lot[$label] = 0;
        }
        $par_lot[$label] += $achat['cout_total'];
    }

} catch (Exception $e) {
    $achats = [];
    $par_aliment = [];
    $par_lot = [];
    $total_general = 0;
    $error = $e->getMessage();
}

// Récupérer uniquement les lots de cette espèce pour le filtre
try {
    $stmt = $pdo->prepare("SELECT id, nom_lot FROM lots WHERE espece_id = ? ORDER BY nom_lot");
    $stmt->execute([$espece_id]);
    $lots = $stmt->fetchAll();
} catch (Exception $e) {
    $lots = [];
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div style="padding: 10px 0;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
        <h1 style="margin: 0; font-size: 28px; color: #1f2937;">
            <?php echo htmlspecialchars($espece['icone'] . ' Rapport de Dépenses — ' . $espece['nom']); ?>
        </h1>
        <a href="export_pdf.php?espece_id=<?php echo $espece_id; ?>&lot_filter=<?php echo urlencode($filter_lot_id); ?>&date_debut=<?php echo urlencode($date_debut); ?>&date_fin=<?php echo urlencode($date_fin); ?>" class="btn btn-primary">
            <i class="fas fa-file-pdf"></i> Télécharger en PDF
        </a>
    </div>

    <!-- FILTRES -->
    <div class="card" style="margin-bottom: 30px;">
        <div class="card-header">
            <h3 class="card-title">Filtres</h3>
        </div>

        <form method="GET" style="padding: 20px;">
            <input type="hidden" name="espece_id" value="<?php echo $espece_id; ?>">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px;">
                <div class="form-group">
                    <label for="lot_filter">Lot</label>
                    <select id="lot_filter" name="lot_filter">
                        <option value="">-- Tous les lots de <?php echo htmlspecialchars($espece['nom']); ?> --</option>
                        <?php foreach ($lots as $lot): ?>
                            <option value="<?php echo $lot['id']; ?>" <?php echo $filter_lot_id === (int)$lot['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($lot['nom_lot']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="date_debut">Date de Début</label>
                    <input type="date" id="date_debut" name="date_debut" value="<?php echo htmlspecialchars($date_debut); ?>">
                </div>

                <div class="form-group">
                    <label for="date_fin">Date de Fin</label>
                    <input type="date" id="date_fin" name="date_fin" value="<?php echo htmlspecialchars($date_fin); ?>">
                </div>

                <div style="display: flex; align-items: flex-end; gap: 10px;">
                    <button type="submit" class="btn btn-primary" style="flex: 1;">
                        <i class="fas fa-search"></i> Filtrer
                    </button>
                    <a href="rapports.php?espece_id=<?php echo $espece_id; ?>" class="btn btn-secondary">
                        <i class="fas fa-redo"></i> Réinitialiser
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- STATISTIQUES RÉSUMÉ -->
    <div class="grid grid-3" style="margin-bottom: 30px;">
        <div class="stat-box success">
            <div class="stat-label">Total Achats</div>
            <div class="stat-value"><?php echo number_format(count($achats)); ?></div>
        </div>

        <div class="stat-box warning">
            <div class="stat-label">Dépenses Totales</div>
            <div class="stat-value"><?php echo number_format($total_general, 0); ?> FCFA</div>
        </div>

        <div class="stat-box">
            <div class="stat-label">Dépense Moyenne</div>
            <div class="stat-value"><?php echo count($achats) > 0 ? number_format($total_general / count($achats), 0) : 0; ?> FCFA</div>
        </div>
    </div>

    <!-- DÉPENSES PAR ALIMENT -->
    <div class="card" style="margin-bottom: 30px;">
        <div class="card-header">
            <h3 class="card-title">Dépenses par Type d'Aliment</h3>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Aliment</th>
                        <th>Nombre d'Achats</th>
                        <th>Dépense Totale</th>
                        <th>% du Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($par_aliment as $aliment => $total): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($aliment); ?></td>
                            <td><?php echo count(array_filter($achats, fn($a) => $a['nom_aliment'] === $aliment)); ?></td>
                            <td><strong><?php echo number_format($total, 0); ?> FCFA</strong></td>
                            <td><?php echo $total_general > 0 ? number_format(($total / $total_general) * 100, 1) : 0; ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- DÉPENSES PAR LOT -->
    <div class="card" style="margin-bottom: 30px;">
        <div class="card-header">
            <h3 class="card-title">Dépenses par Lot (<?php echo htmlspecialchars($espece['nom']); ?>)</h3>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Lot</th>
                        <th>Nombre d'Achats</th>
                        <th>Dépense Totale</th>
                        <th>% du Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($par_lot as $lot_label => $total): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($lot_label); ?></td>
                            <td><?php echo count(array_filter($achats, fn($a) => $a['nom_lot'] === $lot_label)); ?></td>
                            <td><strong><?php echo number_format($total, 0); ?> FCFA</strong></td>
                            <td><?php echo $total_general > 0 ? number_format(($total / $total_general) * 100, 1) : 0; ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- DÉTAIL DE TOUS LES ACHATS -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Détail de Tous les Achats — <?php echo htmlspecialchars($espece['nom']); ?></h3>
        </div>

        <?php if (empty($achats)): ?>
            <div style="text-align: center; padding: 30px; color: #6b7280;">
                <i class="fas fa-inbox" style="font-size: 32px; margin-bottom: 10px;"></i>
                <p>Aucun achat trouvé avec les filtres appliqués</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Lot</th>
                            <th>Aliment</th>
                            <th>Quantité</th>
                            <th>Prix Unitaire</th>
                            <th>Coût Total</th>
                            <th>Fournisseur</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($achats as $achat): ?>
                            <tr>
                                <td><?php echo date('d/m/Y', strtotime($achat['date_achat'])); ?></td>
                                <td><?php echo htmlspecialchars($achat['nom_lot']); ?></td>
                                <td><?php echo htmlspecialchars($achat['nom_aliment']); ?></td>
                                <td><?php echo number_format($achat['quantite'], 2); ?> kg</td>
                                <td><?php echo number_format($achat['prix_unitaire'], 0); ?> FCFA</td>
                                <td><strong><?php echo number_format($achat['cout_total'], 0); ?> FCFA</strong></td>
                                <td><?php echo htmlspecialchars($achat['fournisseur'] ?? '-'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="background-color: #f3f4f6; font-weight: bold;">
                            <td colspan="5" style="text-align: right;">TOTAL GÉNÉRAL:</td>
                            <td><?php echo number_format($total_general, 0); ?> FCFA</td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
