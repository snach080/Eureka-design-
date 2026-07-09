<?php
$page_title = 'Tableau de Bord';
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/database.php';

checkLogin();

try {
    // ─── PAR ESPÈCE ────────────────────────────────────────────
    $stmt = $pdo->query('SELECT * FROM especes ORDER BY nom ASC');
    $especes = $stmt->fetchAll();

    foreach ($especes as &$esp) {
        $eid = $esp['id'];

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM lots WHERE espece_id = ? AND statut = "en_cours"');
        $stmt->execute([$eid]);
        $esp['lots_actifs'] = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT COALESCE(SUM(quantite_initiale),0) FROM lots WHERE espece_id = ? AND statut = "en_cours"');
        $stmt->execute([$eid]);
        $esp['total_initial'] = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT COALESCE(SUM(s.quantite_morte),0)
                                FROM suivi_quotidien s JOIN lots l ON s.lot_id = l.id
                                WHERE l.espece_id = ? AND l.statut = "en_cours"');
        $stmt->execute([$eid]);
        $esp['total_morts'] = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT COALESCE(SUM(v.quantite_vendue),0)
                                FROM ventes v JOIN lots l ON v.lot_id = l.id
                                WHERE l.espece_id = ? AND l.statut = "en_cours"');
        $stmt->execute([$eid]);
        $esp['total_vendus'] = (int) $stmt->fetchColumn();

        $esp['vivants_estimes'] = max(0, $esp['total_initial'] - $esp['total_morts'] - $esp['total_vendus']);
        $esp['taux_survie'] = $esp['total_initial'] > 0
            ? round(($esp['vivants_estimes'] / $esp['total_initial']) * 100, 1) : 0;
    }
    unset($esp);

    $lots_actifs_total = array_sum(array_column($especes, 'lots_actifs'));

    // Dépenses alimentation ce mois
    $stmt = $pdo->query('SELECT COALESCE(SUM(cout_total), 0) as total
                         FROM aliments_achats
                         WHERE MONTH(date_achat) = MONTH(NOW()) AND YEAR(date_achat) = YEAR(NOW())');
    $depenses_alim_mois = $stmt->fetch()['total'] ?? 0;

    // Dépenses personnalisées ce mois
    $stmt = $pdo->query('SELECT COALESCE(SUM(cout_total), 0) as total
                         FROM depenses_personnalisees
                         WHERE MONTH(date_depense) = MONTH(NOW()) AND YEAR(date_depense) = YEAR(NOW())');
    $depenses_perso_mois = $stmt->fetch()['total'] ?? 0;

    $depenses_mois = $depenses_alim_mois + $depenses_perso_mois;

    // Dépenses totales (aliments + perso)
    $stmt = $pdo->query('SELECT COALESCE(SUM(cout_total), 0) as total FROM aliments_achats');
    $depenses_alim_total = $stmt->fetch()['total'] ?? 0;
    $stmt = $pdo->query('SELECT COALESCE(SUM(cout_total), 0) as total FROM depenses_personnalisees');
    $depenses_perso_total = $stmt->fetch()['total'] ?? 0;
    $depenses_total = $depenses_alim_total + $depenses_perso_total;

    // 5 derniers achats d'aliments (toutes espèces)
    $stmt = $pdo->query('SELECT aa.date_achat, aa.cout_total, at.nom_aliment, l.nom_lot, e.nom AS espece_nom, e.icone AS espece_icone
                         FROM aliments_achats aa
                         JOIN aliments_types at ON aa.aliment_id = at.id
                         JOIN lots l ON aa.lot_id = l.id
                         JOIN especes e ON l.espece_id = e.id
                         ORDER BY aa.date_achat DESC, aa.id DESC LIMIT 5');
    $derniers_achats = $stmt->fetchAll();

    // 5 derniers suivis (toutes espèces)
    $stmt = $pdo->query("SELECT s.date_suivi, s.quantite_morte, s.poids_moyen, l.nom_lot, e.nom AS espece_nom, e.icone AS espece_icone
                         FROM suivi_quotidien s
                         JOIN lots l ON s.lot_id = l.id
                         JOIN especes e ON l.espece_id = e.id
                         ORDER BY s.date_suivi DESC LIMIT 5");
    $derniers_suivis = $stmt->fetchAll();

    // Données graphique : dépenses 7 derniers jours
    $stmt = $pdo->query('SELECT DATE(date_achat) as jour, SUM(cout_total) as total
                         FROM aliments_achats
                         WHERE date_achat >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                         GROUP BY DATE(date_achat) ORDER BY jour ASC');
    $chart_data = $stmt->fetchAll();

} catch (Exception $e) {
    $especes = [];
    $lots_actifs_total = 0;
    $depenses_mois = $depenses_total = 0;
    $derniers_achats = $derniers_suivis = $chart_data = [];
}

// Préparer données graphique (7 jours complets)
$jours_labels = [];
$jours_valeurs = [];
$chart_map = [];
foreach ($chart_data as $row) {
    $chart_map[$row['jour']] = $row['total'];
}
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $jours_labels[] = date('d/m', strtotime($date));
    $jours_valeurs[] = (int)($chart_map[$date] ?? 0);
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="dashboard-header">
    <h2 class="dashboard-welcome"><i class="fas fa-hand-wave" style="margin-right:8px;"></i>Bienvenue, <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?></h2>
    <p class="dashboard-subtitle"><?php echo date('l d F Y'); ?></p>
</div>

<!-- STATS PAR ESPÈCE (dynamique) -->
<?php foreach ($especes as $esp): ?>
<div class="section-label" style="font-weight:600;color:#374151;margin:20px 0 8px;">
    <i class="fas <?php echo htmlspecialchars($esp['icone']); ?>" style="margin-right:8px;"></i><?php echo htmlspecialchars($esp['nom']); ?>
</div>
<div class="stats-row">
    <div class="stat-card">
        <div class="stat-label">Lots actifs</div>
        <div class="stat-value"><?php echo number_format($esp['lots_actifs']); ?></div>
        <div class="stat-change">En cours d'élevage</div>
    </div>
    <div class="stat-card">
        <div class="stat-label"><?php echo htmlspecialchars(ucfirst($esp['unite_animal'])); ?>s vivants estimés</div>
        <div class="stat-value"><?php echo number_format($esp['vivants_estimes']); ?></div>
        <div class="stat-change">Survie : <?php echo $esp['taux_survie']; ?>% (init. <?php echo number_format($esp['total_initial']); ?>)</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Mortalité (lots actifs)</div>
        <div class="stat-value"><?php echo number_format($esp['total_morts']); ?></div>
        <div class="stat-change">Total décès enregistrés</div>
    </div>
</div>
<?php endforeach; ?>

<?php if (empty($especes)): ?>
    <div class="card" style="text-align:center; padding:40px; margin:20px 0;">
        <p style="color:#6b7280;">Aucune espèce enregistrée pour le moment.</p>
        <a href="<?php echo BASE_URL; ?>/modules/especes/index.php" class="btn btn-primary" style="margin-top:10px;">
            <i class="fas fa-plus"></i> Ajouter une espèce
        </a>
    </div>
<?php endif; ?>

<!-- STATS GLOBALES -->
<div class="section-label" style="font-weight:600;color:#374151;margin:20px 0 8px;"><i class="fas fa-chart-pie" style="margin-right:8px;"></i>Global</div>
<div class="stats-row">
    <div class="stat-card">
        <div class="stat-label">Lots actifs (toutes espèces)</div>
        <div class="stat-value"><?php echo number_format($lots_actifs_total); ?></div>
        <div class="stat-change"><?php echo count($especes); ?> espèce(s) suivie(s)</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Dépenses alimentation & divers</div>
        <div class="stat-value"><?php echo number_format($depenses_mois, 0); ?> FCFA</div>
        <div class="stat-change">Ce mois-ci</div>
    </div>
</div>

<!-- ACCÈS RAPIDES -->
<div class="modules-grid" style="margin: 24px 0;">
    <?php foreach ($especes as $esp): ?>
    <div class="module-card" onclick="window.location.href='<?php echo BASE_URL; ?>/modules/elevage/index.php?espece_id=<?php echo $esp['id']; ?>'">
        <div class="module-icon" style="font-size:36px;"><i class="fas <?php echo htmlspecialchars($esp['icone']); ?>" style="color:#3b82f6;"></i></div>
        <div class="module-name"><?php echo htmlspecialchars($esp['nom']); ?></div>
        <div class="module-value"><?php echo number_format($esp['lots_actifs']); ?></div>
        <small style="color:#6b7280;">Lots actifs</small>
    </div>
    <?php endforeach; ?>
    <div class="module-card" onclick="window.location.href='<?php echo BASE_URL; ?>/modules/especes/index.php'">
        <div class="module-icon" style="font-size:32px;"><i class="fas fa-plus-circle" style="color:#3b82f6;"></i></div>
        <div class="module-name">Gérer les Espèces</div>
        <div class="module-value"><?php echo count($especes); ?></div>
        <small style="color:#6b7280;">Espèce(s) enregistrée(s)</small>
    </div>
    <div class="module-card" onclick="window.location.href='<?php echo BASE_URL; ?>/modules/alimentation/'">
        <div class="module-icon" style="font-size:32px;"><i class="fas fa-leaf" style="color:#10b981;"></i></div>
        <div class="module-name">Alimentation</div>
        <div class="module-value"><?php echo number_format($depenses_total, 0); ?></div>
        <small style="color:#6b7280;">FCFA total dépensé</small>
    </div>
    <div class="module-card" onclick="window.location.href='<?php echo BASE_URL; ?>/modules/alimentation/rapports.php'">
        <div class="module-icon" style="font-size:32px;"><i class="fas fa-file-alt" style="color:#f59e0b;"></i></div>
        <div class="module-name">Rapports & Exports</div>
        <div class="module-value">PDF</div>
        <small style="color:#6b7280;">Exporter les données</small>
    </div>
</div>

<!-- GRAPHIQUE + ACTIVITÉS -->
<div class="charts-row">
    <div class="chart-card">
        <div class="chart-title">Dépenses alimentation — 7 derniers jours (FCFA)</div>
        <div class="chart-container">
            <canvas id="trendChart"></canvas>
        </div>
    </div>

    <div class="chart-card">
        <div class="chart-title" style="margin-bottom:12px;">Dernières activités</div>

        <?php if (empty($derniers_achats) && empty($derniers_suivis)): ?>
            <p style="color:#9ca3af;text-align:center;padding:20px 0;">Aucune activité enregistrée</p>
        <?php endif; ?>

        <?php foreach ($derniers_achats as $a): ?>
        <div class="activity-item">
            <div class="activity-icon" style="background-color:#dbeafe;">
                <i class="fas fa-shopping-cart" style="color:#3b82f6;"></i>
            </div>
            <div class="activity-content">
                <div class="activity-title"><i class="fas <?php echo htmlspecialchars($a['espece_icone']); ?>" style="margin-right:6px;"></i>Achat — <?php echo htmlspecialchars($a['nom_aliment']); ?></div>
                <div class="activity-description">
                    Lot : <?php echo htmlspecialchars($a['nom_lot']); ?> —
                    <?php echo number_format($a['cout_total'], 0); ?> FCFA
                </div>
            </div>
            <div class="activity-time"><?php echo date('d/m/Y', strtotime($a['date_achat'])); ?></div>
        </div>
        <?php endforeach; ?>

        <?php foreach ($derniers_suivis as $s): ?>
        <div class="activity-item">
            <div class="activity-icon" style="background-color:#fef3c7;">
                <i class="fas fa-clipboard-list" style="color:#f59e0b;"></i>
            </div>
            <div class="activity-content">
                <div class="activity-title"><i class="fas <?php echo htmlspecialchars($s['espece_icone']); ?>" style="margin-right:6px;"></i>Suivi — <?php echo htmlspecialchars($s['nom_lot']); ?></div>
                <div class="activity-description">
                    <?php echo number_format($s['quantite_morte'] ?? 0); ?> mort(s)
                    <?php if ($s['poids_moyen']): ?>
                        — Poids moy. : <?php echo number_format($s['poids_moyen'], 2); ?> kg
                    <?php endif; ?>
                </div>
            </div>
            <div class="activity-time"><?php echo date('d/m/Y', strtotime($s['date_suivi'])); ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>
<script>
const ctx = document.getElementById('trendChart');
if (ctx) {
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($jours_labels); ?>,
            datasets: [{
                label: 'Dépenses (FCFA)',
                data: <?php echo json_encode($jours_valeurs); ?>,
                backgroundColor: 'rgba(59,130,246,0.7)',
                borderColor: '#3b82f6',
                borderWidth: 1,
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: v => v.toLocaleString('fr-FR') + ' F'
                    }
                }
            }
        }
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
