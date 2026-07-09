<?php
$page_title = 'Détails du Lot';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

$lot_id = intval($_GET['id'] ?? 0);

if ($lot_id <= 0) {
    header('Location: ' . BASE_URL . '/modules/especes/index.php');
    exit();
}

try {
    $stmt = $pdo->prepare('SELECT l.*, e.nom AS espece_nom, e.icone AS espece_icone, e.unite_animal, e.jours_min_vente, e.jours_max_vente
                            FROM lots l JOIN especes e ON e.id = l.espece_id WHERE l.id = ?');
    $stmt->execute([$lot_id]);
    $lot = $stmt->fetch();

    if (!$lot) {
        header('Location: ' . BASE_URL . '/modules/especes/index.php');
        exit();
    }

    $unite = $lot['unite_animal'];
    $uniteMaj = ucfirst($unite);
    $jMin = (int) $lot['jours_min_vente'];
    $jMax = (int) $lot['jours_max_vente'];

    // Récupérer le suivi quotidien
    $stmt = $pdo->prepare('SELECT * FROM suivi_quotidien WHERE lot_id = ? ORDER BY date_suivi DESC');
    $stmt->execute([$lot_id]);
    $suivi = $stmt->fetchAll();

    // Récupérer les aliments achetés
    $stmt = $pdo->prepare("SELECT aa.*, at.nom_aliment, at.unite_mesure FROM aliments_achats aa 
                          JOIN aliments_types at ON aa.aliment_id = at.id 
                          WHERE aa.lot_id = ? ORDER BY aa.date_achat DESC");
    $stmt->execute([$lot_id]);
    $aliments = $stmt->fetchAll();

    // Récupérer les dépenses personnalisées
    $stmt = $pdo->prepare("SELECT * FROM depenses_personnalisees WHERE lot_id = ? ORDER BY date_depense DESC");
    $stmt->execute([$lot_id]);
    $depenses_perso = $stmt->fetchAll();

    // Récupérer les ventes
    $stmt = $pdo->prepare('SELECT * FROM ventes WHERE lot_id = ? ORDER BY date_vente DESC');
    $stmt->execute([$lot_id]);
    $ventes = $stmt->fetchAll();

    // -----------------------------------------------
    // CALCUL DES STATISTIQUES
    // -----------------------------------------------
    $total_depenses_aliments = array_sum(array_column($aliments, 'cout_total'));
    $total_depenses_perso    = array_sum(array_column($depenses_perso, 'cout_total'));
    $total_ventes_qty        = array_sum(array_column($ventes, 'quantite_vendue'));
    $total_recettes          = array_sum(array_column($ventes, 'montant_total'));
    $cout_achat              = floatval($lot['cout_achat'] ?? 0);
    $total_depenses_calc     = $cout_achat + $total_depenses_aliments + $total_depenses_perso;
    $benefice_calc           = $total_recettes - $total_depenses_calc;
    $marge_pct               = $total_depenses_calc > 0 ? round(($benefice_calc / $total_depenses_calc) * 100, 1) : 0;

    // Mortalité
    $total_morts     = array_sum(array_column($suivi, 'quantite_morte'));
    $vivants_actuels = max(0, $lot['quantite_initiale'] - $total_morts - $total_ventes_qty);
    $taux_survie     = $lot['quantite_initiale'] > 0
        ? round((($vivants_actuels + $total_ventes_qty) / $lot['quantite_initiale']) * 100, 1) : 0;
    $taux_mortalite  = 100 - $taux_survie;

    // Dernier poids moyen
    $dernier_poids = null;
    foreach ($suivi as $s) {
        if (!empty($s['poids_moyen'])) { $dernier_poids = $s['poids_moyen']; break; }
    }

    // -----------------------------------------------
    // CALCUL JOURS D'ÉLEVAGE (fenêtre de vente propre à l'espèce)
    // -----------------------------------------------
    $date_debut   = new DateTime($lot['date_debut']);
    $date_auj     = new DateTime();
    $jours_eleves = (int)$date_debut->diff($date_auj)->days;
    $peut_vendre  = ($jours_eleves >= $jMin && ($jMax <= 0 || $jours_eleves <= $jMax) && $lot['statut'] === 'en_cours');
    $jours_avant_vente = max(0, $jMin - $jours_eleves);
    $jours_restants_vente = $jMax > 0 ? max(0, $jMax - $jours_eleves) : null;

} catch (Exception $e) {
    $error = $e->getMessage();
    $lot = null;
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div style="padding: 10px 0;">
    <?php if (isset($error)): ?>
        <div style="background-color: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px;">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <?php if ($lot): ?>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 12px;">
            <div>
                <h1 style="margin: 0; font-size: 28px; color: #1f2937;"><?php echo htmlspecialchars($lot['espece_icone']); ?> <?php echo htmlspecialchars($lot['nom_lot']); ?></h1>
                <p style="color: #6b7280; margin: 5px 0;">
                    <?php echo htmlspecialchars($lot['espece_nom']); ?> &nbsp;·&nbsp;
                    Lot démarré le <?php echo date('d/m/Y', strtotime($lot['date_debut'])); ?>
                    &nbsp;·&nbsp; <strong><?php echo $jours_eleves; ?> jours</strong> d'élevage
                </p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a href="export_lot_pdf.php?id=<?php echo $lot['id']; ?>" class="btn btn-danger" target="_blank">
                    <i class="fas fa-file-pdf"></i> Exporter PDF
                </a>
                <a href="edit_lot.php?id=<?php echo $lot['id']; ?>" class="btn btn-warning">
                    <i class="fas fa-edit"></i> Modifier
                </a>
                <a href="index.php?espece_id=<?php echo $lot['espece_id']; ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Retour
                </a>
            </div>
        </div>

        <!-- BANDEAU ÉTAT DE VENTE -->
        <?php if ($lot['statut'] === 'en_cours'): ?>
        <?php if ($jours_eleves < $jMin): ?>
        <div style="background:#fef9c3; border-left:5px solid #eab308; padding:14px 18px; border-radius:8px; margin-bottom:24px; display:flex; align-items:center; gap:12px;">
            <span style="font-size:22px;">⏳</span>
            <div>
                <strong style="color:#92400e;">Vente pas encore possible</strong><br>
                <span style="color:#78350f; font-size:14px;">Les <?php echo htmlspecialchars($unite); ?>s ne peuvent être vendus qu'à partir de <strong><?php echo $jMin; ?> jours</strong>. 
                Encore <strong><?php echo $jours_avant_vente; ?> jour(s)</strong> avant la fenêtre de vente (Jour <?php echo $jours_eleves; ?>/<?php echo $jMin; ?>).</span>
            </div>
        </div>
        <?php elseif ($jMax > 0 && $jours_eleves > $jMax): ?>
        <div style="background:#fee2e2; border-left:5px solid #ef4444; padding:14px 18px; border-radius:8px; margin-bottom:24px; display:flex; align-items:center; gap:12px;">
            <span style="font-size:22px;">⚠️</span>
            <div>
                <strong style="color:#991b1b;">Délai de vente dépassé !</strong><br>
                <span style="color:#7f1d1d; font-size:14px;">Le lot a <strong><?php echo $jours_eleves; ?> jours</strong>. La fenêtre de vente recommandée (<?php echo $jMin; ?>–<?php echo $jMax; ?> jours) est dépassée. Pensez à clôturer ce lot.</span>
            </div>
        </div>
        <?php else: ?>
        <div style="background:#f0fdf4; border-left:5px solid #22c55e; padding:14px 18px; border-radius:8px; margin-bottom:24px; display:flex; align-items:center; gap:12px;">
            <span style="font-size:22px;">✅</span>
            <div>
                <strong style="color:#166534;">Fenêtre de vente ouverte !</strong><br>
                <span style="color:#14532d; font-size:14px;">Jour <strong><?php echo $jours_eleves; ?></strong>
                <?php if ($jMax > 0): ?> — vous pouvez vendre jusqu'au jour <?php echo $jMax; ?> (<strong><?php echo $jours_restants_vente; ?> jour(s) restants</strong>).<?php endif; ?></span>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <!-- STATISTIQUES DU LOT -->
        <div class="grid grid-4" style="margin-bottom: 30px;">
            <div class="stat-box success">
                <div class="stat-label">Quantité Initiale</div>
                <div class="stat-value"><?php echo number_format($lot['quantite_initiale']); ?></div>
                <div class="stat-change"><?php echo htmlspecialchars(ucfirst($unite)); ?>s à l'entrée</div>
            </div>

            <div class="stat-box success">
                <div class="stat-label">Vivants actuels</div>
                <div class="stat-value"><?php echo number_format($vivants_actuels); ?></div>
                <div class="stat-change">Après morts et ventes</div>
            </div>

            <div class="stat-box danger">
                <div class="stat-label">Total Morts</div>
                <div class="stat-value"><?php echo number_format($total_morts); ?></div>
                <div class="stat-change negative">Mortalité : <?php echo $taux_mortalite; ?>%</div>
            </div>

            <div class="stat-box warning">
                <div class="stat-label">Coût Achat <?php echo htmlspecialchars($uniteMaj); ?>s</div>
                <div class="stat-value"><?php echo number_format($cout_achat, 0); ?> FCFA</div>
                <div class="stat-change"><?php echo number_format($lot['prix_achat_unitaire'] ?? 0, 0); ?> FCFA × <?php echo number_format($lot['quantite_initiale']); ?></div>
            </div>

            <div class="stat-box warning">
                <div class="stat-label">Dépenses Aliments</div>
                <div class="stat-value"><?php echo number_format($total_depenses_aliments, 0); ?> FCFA</div>
                <div class="stat-change">En kg / litre</div>
            </div>

            <div class="stat-box warning">
                <div class="stat-label">Dépenses Diverses</div>
                <div class="stat-value"><?php echo number_format($total_depenses_perso, 0); ?> FCFA</div>
                <div class="stat-change"><?php echo count($depenses_perso); ?> entrée(s) personnalisée(s)</div>
            </div>

            <div class="stat-box" style="background:#f0fdf4; border-left:4px solid #22c55e;">
                <div class="stat-label">Total Recettes Ventes</div>
                <div class="stat-value" style="color:#16a34a;"><?php echo number_format($total_recettes, 0); ?> FCFA</div>
                <div class="stat-change"><?php echo number_format($total_ventes_qty); ?> <?php echo htmlspecialchars($unite); ?>(s) vendu(s)</div>
            </div>

            <?php
                $depenses_label = $lot['statut'] === 'termine' ? floatval($lot['total_depenses'] ?? $total_depenses_calc) : $total_depenses_calc;
                $benefice_label = $lot['statut'] === 'termine' ? floatval($lot['benefice_net'] ?? $benefice_calc) : $benefice_calc;
                $box_color   = $benefice_label > 0 ? '#f0fdf4' : ($benefice_label < 0 ? '#fff1f2' : '#f9fafb');
                $border_color = $benefice_label > 0 ? '#22c55e' : ($benefice_label < 0 ? '#ef4444' : '#9ca3af');
                $text_color  = $benefice_label > 0 ? '#16a34a' : ($benefice_label < 0 ? '#dc2626' : '#374151');
                $icon        = $benefice_label > 0 ? '📈 BÉNÉFICE' : ($benefice_label < 0 ? '📉 PERTE' : '➡️ ÉQUILIBRE');
                $marge_affichee = $lot['statut'] === 'termine' 
                    ? ($depenses_label > 0 ? round(($benefice_label/$depenses_label)*100,1) : 0) 
                    : $marge_pct;
            ?>
            <div class="stat-box" style="background:<?php echo $box_color; ?>; border-left:4px solid <?php echo $border_color; ?>;">
                <div class="stat-label"><?php echo $lot['statut'] === 'termine' ? $icon : 'Résultat Estimé'; ?></div>
                <div class="stat-value" style="color:<?php echo $text_color; ?>;"><?php echo ($benefice_label >= 0 ? '+' : '') . number_format($benefice_label, 0); ?> FCFA</div>
                <div class="stat-change">Marge : <strong><?php echo ($marge_affichee >= 0 ? '+' : '') . $marge_affichee; ?>%</strong></div>
            </div>

            <div class="stat-box">
                <div class="stat-label">Durée élevage</div>
                <div class="stat-value"><?php echo $jours_eleves; ?> j</div>
                <div class="stat-change">
                    <?php 
                    if ($jours_eleves < $jMin) echo "Vente dans $jours_avant_vente j";
                    elseif ($jMax <= 0 || $jours_eleves <= $jMax) echo "✅ Vente possible";
                    else echo "⚠️ Dépasse {$jMax}j";
                    ?>
                </div>
            </div>

            <div class="stat-box">
                <div class="stat-label">Statut</div>
                <div class="stat-value" style="font-size:18px;">
                    <?php echo $lot['statut'] === 'en_cours' ? '🟢 En cours' : '🔴 Terminé'; ?>
                </div>
                <?php if ($lot['date_fin']): ?>
                    <div class="stat-change">Fin : <?php echo date('d/m/Y', strtotime($lot['date_fin'])); ?></div>
                <?php endif; ?>
            </div>
        </div>

        <!-- RÉCAPITULATIF DÉPENSES -->
        <div class="card" style="margin-bottom: 30px; border-left: 4px solid #8b5cf6;">
            <div style="padding: 18px 20px;">
                <h3 style="margin:0 0 14px; color:#5b21b6; font-size:16px;"><i class="fas fa-calculator"></i> Récapitulatif des Dépenses & Marge</h3>
                <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(180px,1fr)); gap:12px;">
                    <div style="background:#f5f3ff; padding:12px; border-radius:8px; text-align:center;">
                        <div style="font-size:11px; color:#7c3aed; font-weight:600; text-transform:uppercase;">Achat <?php echo htmlspecialchars($uniteMaj); ?>s</div>
                        <div style="font-size:18px; font-weight:700; color:#4c1d95;"><?php echo number_format($cout_achat, 0); ?> FCFA</div>
                    </div>
                    <div style="background:#fef3c7; padding:12px; border-radius:8px; text-align:center;">
                        <div style="font-size:11px; color:#d97706; font-weight:600; text-transform:uppercase;">Aliments (kg)</div>
                        <div style="font-size:18px; font-weight:700; color:#92400e;"><?php echo number_format($total_depenses_aliments, 0); ?> FCFA</div>
                    </div>
                    <div style="background:#fce7f3; padding:12px; border-radius:8px; text-align:center;">
                        <div style="font-size:11px; color:#be185d; font-weight:600; text-transform:uppercase;">Dépenses Diverses</div>
                        <div style="font-size:18px; font-weight:700; color:#9d174d;"><?php echo number_format($total_depenses_perso, 0); ?> FCFA</div>
                    </div>
                    <div style="background:#fff1f2; padding:12px; border-radius:8px; text-align:center; border:2px solid #fca5a5;">
                        <div style="font-size:11px; color:#dc2626; font-weight:600; text-transform:uppercase;">TOTAL DÉPENSES</div>
                        <div style="font-size:20px; font-weight:800; color:#dc2626;"><?php echo number_format($total_depenses_calc, 0); ?> FCFA</div>
                    </div>
                    <div style="background:#f0fdf4; padding:12px; border-radius:8px; text-align:center; border:2px solid #86efac;">
                        <div style="font-size:11px; color:#16a34a; font-weight:600; text-transform:uppercase;">RECETTES</div>
                        <div style="font-size:20px; font-weight:800; color:#16a34a;"><?php echo number_format($total_recettes, 0); ?> FCFA</div>
                    </div>
                    <div style="background:<?php echo $benefice_calc >= 0 ? '#f0fdf4' : '#fff1f2'; ?>; padding:12px; border-radius:8px; text-align:center; border:2px solid <?php echo $benefice_calc >= 0 ? '#22c55e' : '#ef4444'; ?>;">
                        <div style="font-size:11px; color:<?php echo $benefice_calc >= 0 ? '#166534' : '#991b1b'; ?>; font-weight:600; text-transform:uppercase;">MARGE BÉNÉFICE</div>
                        <div style="font-size:20px; font-weight:800; color:<?php echo $benefice_calc >= 0 ? '#16a34a' : '#dc2626'; ?>;">
                            <?php echo ($benefice_calc >= 0 ? '+' : '') . number_format($benefice_calc, 0); ?> FCFA
                        </div>
                        <div style="font-size:13px; color:<?php echo $benefice_calc >= 0 ? '#16a34a' : '#dc2626'; ?>; font-weight:600;">
                            <?php echo ($marge_pct >= 0 ? '+' : '') . $marge_pct; ?>%
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SECTION ALIMENTS (kg/litre) -->
        <div class="card" style="margin-bottom: 30px;">
            <div class="card-header">
                <div>
                    <h2 class="card-title">🌾 Aliments Achetés (en kg / litre)</h2>
                    <p class="card-subtitle">Achats d'aliments avec quantité en kg ou en litre</p>
                </div>
                <a href="<?php echo BASE_URL; ?>/modules/alimentation/index.php?lot_id=<?php echo $lot['id']; ?>&espece_id=<?php echo $lot['espece_id']; ?>" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Ajouter un Aliment
                </a>
            </div>

            <?php if (empty($aliments)): ?>
                <div style="text-align: center; padding: 30px; color: #6b7280;">
                    <i class="fas fa-inbox" style="font-size: 32px; margin-bottom: 10px;"></i>
                    <p>Aucun achat d'aliment enregistré pour ce lot</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Aliment</th>
                                <th>Quantité</th>
                                <th>Prix Unitaire</th>
                                <th>Coût Total</th>
                                <th>Date</th>
                                <th>Fournisseur</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($aliments as $aliment): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($aliment['nom_aliment']); ?></td>
                                    <td><?php echo number_format($aliment['quantite'], 2); ?> <?php echo htmlspecialchars($aliment['unite_mesure'] ?? 'kg'); ?></td>
                                    <td><?php echo number_format($aliment['prix_unitaire'], 0); ?> FCFA/<?php echo htmlspecialchars($aliment['unite_mesure'] ?? 'kg'); ?></td>
                                    <td><strong><?php echo number_format($aliment['cout_total'], 0); ?> FCFA</strong></td>
                                    <td><?php echo date('d/m/Y', strtotime($aliment['date_achat'])); ?></td>
                                    <td><?php echo htmlspecialchars($aliment['fournisseur'] ?? '-'); ?></td>
                                    <td>
                                        <button class="btn btn-small btn-danger" onclick="deleteAliment(<?php echo $aliment['id']; ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background:#fef3c7; font-weight:bold;">
                                <td>TOTAL ALIMENTS</td>
                                <td>—</td><td>—</td>
                                <td><?php echo number_format($total_depenses_aliments, 0); ?> FCFA</td>
                                <td colspan="3"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- SECTION DÉPENSES PERSONNALISÉES -->
        <div class="card" style="margin-bottom: 30px;">
            <div class="card-header">
                <div>
                    <h2 class="card-title">🧾 Dépenses Personnalisées</h2>
                    <p class="card-subtitle">Médicaments, vaccins, main d'œuvre, litière, électricité… nommez et définissez librement</p>
                </div>
                <?php if ($lot['statut'] === 'en_cours'): ?>
                <button class="btn btn-primary" onclick="openDepenseModal()">
                    <i class="fas fa-plus"></i> Ajouter une Dépense
                </button>
                <?php endif; ?>
            </div>

            <?php if (empty($depenses_perso)): ?>
                <div style="text-align: center; padding: 30px; color: #6b7280;">
                    <i class="fas fa-receipt" style="font-size: 32px; margin-bottom: 10px;"></i>
                    <p>Aucune dépense personnalisée enregistrée</p>
                    <p style="font-size:13px;">Ajoutez des vaccins, médicaments, main d'œuvre, litière, eau, électricité…</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Désignation</th>
                                <th>Quantité</th>
                                <th>Unité</th>
                                <th>Prix Unitaire</th>
                                <th>Coût Total</th>
                                <th>Date</th>
                                <th>Notes</th>
                                <?php if ($lot['statut'] === 'en_cours'): ?><th>Actions</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($depenses_perso as $dp): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($dp['nom_depense']); ?></strong></td>
                                    <td><?php echo number_format($dp['quantite'], 2); ?></td>
                                    <td><?php echo htmlspecialchars($dp['unite'] ?? 'unité'); ?></td>
                                    <td><?php echo number_format($dp['prix_unitaire'], 0); ?> FCFA</td>
                                    <td><strong><?php echo number_format($dp['cout_total'], 0); ?> FCFA</strong></td>
                                    <td><?php echo date('d/m/Y', strtotime($dp['date_depense'])); ?></td>
                                    <td><?php echo htmlspecialchars($dp['notes'] ?? '-'); ?></td>
                                    <?php if ($lot['statut'] === 'en_cours'): ?>
                                    <td>
                                        <button class="btn btn-small btn-danger" onclick="deleteDepensePerso(<?php echo $dp['id']; ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background:#fce7f3; font-weight:bold;">
                                <td>TOTAL DÉPENSES DIVERSES</td>
                                <td>—</td><td>—</td><td>—</td>
                                <td><?php echo number_format($total_depenses_perso, 0); ?> FCFA</td>
                                <td colspan="<?php echo $lot['statut'] === 'en_cours' ? 3 : 2; ?>"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- SECTION VENTES -->
        <div class="card" style="margin-bottom: 30px;">
            <div class="card-header">
                <div>
                    <h2 class="card-title">🛒 Ventes de <?php echo htmlspecialchars($uniteMaj); ?>s</h2>
                    <p class="card-subtitle">Vente possible entre le jour <?php echo $jMin; ?><?php echo $jMax > 0 ? ' et le jour ' . $jMax : ''; ?></p>
                </div>
                <?php if ($lot['statut'] === 'en_cours'): ?>
                <button class="btn btn-primary" onclick="openVenteModal()" <?php if (!$peut_vendre) echo 'title="Vente possible entre ' . $jMin . ($jMax > 0 ? ' et ' . $jMax : '') . ' jours"'; ?>>
                    <i class="fas fa-plus"></i> Ajouter une Vente
                </button>
                <?php endif; ?>
            </div>

            <?php if ($lot['statut'] === 'en_cours' && !$peut_vendre && $jours_eleves < $jMin): ?>
            <div style="background:#fef9c3; padding:12px 18px; margin:0 0 10px; border-radius:6px; font-size:14px; color:#78350f;">
                ⏳ La vente ne sera possible qu'à partir du <strong>jour <?php echo $jMin; ?></strong>. Encore <strong><?php echo $jours_avant_vente; ?> jour(s)</strong>.
            </div>
            <?php elseif ($lot['statut'] === 'en_cours' && $jMax > 0 && $jours_eleves > $jMax): ?>
            <div style="background:#fee2e2; padding:12px 18px; margin:0 0 10px; border-radius:6px; font-size:14px; color:#991b1b;">
                ⚠️ Le délai recommandé de <strong><?php echo $jMax; ?> jours</strong> est dépassé. Vous pouvez quand même enregistrer une vente mais il est conseillé de clôturer ce lot.
            </div>
            <?php endif; ?>

            <?php if (empty($ventes)): ?>
                <div style="text-align: center; padding: 30px; color: #6b7280;">
                    <i class="fas fa-shopping-cart" style="font-size: 32px; margin-bottom: 10px;"></i>
                    <p>Aucune vente enregistrée pour ce lot</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Qté Vendue</th>
                                <th>Prix/<?php echo htmlspecialchars($uniteMaj); ?></th>
                                <th>Montant Total</th>
                                <th>Acheteur</th>
                                <th>Notes</th>
                                <?php if ($lot['statut'] === 'en_cours'): ?><th>Actions</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ventes as $v): ?>
                                <tr>
                                    <td><?php echo date('d/m/Y', strtotime($v['date_vente'])); ?></td>
                                    <td><?php echo number_format($v['quantite_vendue']); ?></td>
                                    <td><?php echo number_format($v['prix_unitaire'], 0); ?> FCFA</td>
                                    <td><strong><?php echo number_format($v['montant_total'], 0); ?> FCFA</strong></td>
                                    <td><?php echo htmlspecialchars($v['acheteur'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($v['notes'] ?? '-'); ?></td>
                                    <?php if ($lot['statut'] === 'en_cours'): ?>
                                    <td>
                                        <button class="btn btn-small btn-danger" onclick="deleteVente(<?php echo $v['id']; ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background:#f0fdf4; font-weight:bold;">
                                <td>TOTAL</td>
                                <td><?php echo number_format($total_ventes_qty); ?> <?php echo htmlspecialchars($unite); ?>s</td>
                                <td>—</td>
                                <td><?php echo number_format($total_recettes, 0); ?> FCFA</td>
                                <td colspan="<?php echo $lot['statut'] === 'en_cours' ? 3 : 2; ?>"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- CLÔTURE LOT -->
        <?php if ($lot['statut'] === 'en_cours'): ?>
        <div class="card" style="margin-bottom: 30px; border: 2px solid #ef4444; background:#fff1f2;">
            <div class="card-header" style="border-bottom:1px solid #fecaca;">
                <div>
                    <h2 class="card-title" style="color:#dc2626;"><i class="fas fa-flag-checkered"></i> Clôturer ce Lot</h2>
                    <p class="card-subtitle" style="color:#b91c1c;">Cette action est irréversible — le bilan final (<?php echo htmlspecialchars($unite); ?>s + aliments + dépenses diverses) sera calculé.</p>
                </div>
            </div>
            <div style="padding: 20px;">
                <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px,1fr)); gap:12px; margin-bottom:20px;">
                    <div style="text-align:center; padding:12px; background:#fff; border-radius:8px; border:1px solid #fecaca;">
                        <div style="font-size:11px; color:#6b7280; margin-bottom:4px;"><?php echo htmlspecialchars(strtoupper($unite)); ?>S</div>
                        <div style="font-size:16px; font-weight:700; color:#dc2626;"><?php echo number_format($cout_achat, 0); ?> FCFA</div>
                    </div>
                    <div style="text-align:center; padding:12px; background:#fff; border-radius:8px; border:1px solid #fecaca;">
                        <div style="font-size:11px; color:#6b7280; margin-bottom:4px;">ALIMENTS</div>
                        <div style="font-size:16px; font-weight:700; color:#dc2626;"><?php echo number_format($total_depenses_aliments, 0); ?> FCFA</div>
                    </div>
                    <div style="text-align:center; padding:12px; background:#fff; border-radius:8px; border:1px solid #fecaca;">
                        <div style="font-size:11px; color:#6b7280; margin-bottom:4px;">DÉPENSES DIVERSES</div>
                        <div style="font-size:16px; font-weight:700; color:#dc2626;"><?php echo number_format($total_depenses_perso, 0); ?> FCFA</div>
                    </div>
                    <div style="text-align:center; padding:12px; background:#fff; border-radius:8px; border:2px solid #fca5a5;">
                        <div style="font-size:11px; color:#6b7280; margin-bottom:4px;">TOTAL DÉPENSES</div>
                        <div style="font-size:18px; font-weight:800; color:#dc2626;"><?php echo number_format($total_depenses_calc, 0); ?> FCFA</div>
                    </div>
                    <div style="text-align:center; padding:12px; background:#fff; border-radius:8px; border:2px solid #bbf7d0;">
                        <div style="font-size:11px; color:#6b7280; margin-bottom:4px;">TOTAL RECETTES</div>
                        <div style="font-size:18px; font-weight:800; color:#16a34a;"><?php echo number_format($total_recettes, 0); ?> FCFA</div>
                    </div>
                    <div style="text-align:center; padding:12px; background:#fff; border-radius:8px; border:2px solid <?php echo $benefice_calc >= 0 ? '#bbf7d0' : '#fecaca'; ?>;">
                        <div style="font-size:11px; color:#6b7280; margin-bottom:4px;">RÉSULTAT + MARGE</div>
                        <div style="font-size:18px; font-weight:800; color:<?php echo $benefice_calc >= 0 ? '#16a34a' : '#dc2626'; ?>;">
                            <?php echo ($benefice_calc >= 0 ? '+' : '') . number_format($benefice_calc, 0); ?> FCFA
                        </div>
                        <div style="font-size:13px; font-weight:600; color:<?php echo $benefice_calc >= 0 ? '#16a34a' : '#dc2626'; ?>;">
                            <?php echo ($marge_pct >= 0 ? '+' : '') . $marge_pct; ?>%
                        </div>
                    </div>
                </div>
                <form method="POST" action="cloturer_lot.php" onsubmit="return confirmCloture()">
                    <input type="hidden" name="lot_id" value="<?php echo $lot['id']; ?>">
                    <input type="hidden" name="csrf" value="<?php echo csrfToken(); ?>">
                    <button type="submit" class="btn btn-danger" style="width:100%; padding:14px; font-size:16px; font-weight:700;">
                        <i class="fas fa-flag-checkered"></i> &nbsp; VALIDER ET CLÔTURER CE LOT
                    </button>
                </form>
            </div>
        </div>

        <?php elseif ($lot['statut'] === 'termine'): ?>
        <?php
            $r = $lot['resultat'] ?? 'equilibre';
            $b = floatval($lot['benefice_net'] ?? 0);
            $td = floatval($lot['total_depenses'] ?? 0);
            $m_pct = $td > 0 ? round(($b / $td) * 100, 1) : 0;
            $bg = $r === 'gain' ? '#f0fdf4' : ($r === 'perte' ? '#fff1f2' : '#f9fafb');
            $border = $r === 'gain' ? '#22c55e' : ($r === 'perte' ? '#ef4444' : '#9ca3af');
            $color = $r === 'gain' ? '#16a34a' : ($r === 'perte' ? '#dc2626' : '#374151');
            $icon2 = $r === 'gain' ? '📈 BÉNÉFICE FINAL' : ($r === 'perte' ? '📉 PERTE FINALE' : '➡️ RÉSULTAT ÉQUILIBRÉ');
        ?>
        <div class="card" style="margin-bottom:30px; border:2px solid <?php echo $border; ?>; background:<?php echo $bg; ?>;">
            <div style="padding:25px; text-align:center;">
                <div style="font-size:14px; font-weight:600; color:#6b7280; letter-spacing:1px; margin-bottom:8px;"><?php echo $icon2; ?></div>
                <div style="font-size:42px; font-weight:800; color:<?php echo $color; ?>;">
                    <?php echo ($b >= 0 ? '+' : '') . number_format($b, 0); ?> FCFA
                </div>
                <div style="font-size:18px; font-weight:700; color:<?php echo $color; ?>; margin-top:6px;">
                    Marge : <?php echo ($m_pct >= 0 ? '+' : '') . $m_pct; ?>%
                </div>
                <div style="margin-top:15px; display:flex; justify-content:center; gap:30px; font-size:14px; color:#6b7280; flex-wrap:wrap;">
                    <span>Dépenses totales : <strong><?php echo number_format($lot['total_depenses'] ?? 0, 0); ?> FCFA</strong></span>
                    <span>Recettes totales : <strong><?php echo number_format($lot['total_recettes'] ?? 0, 0); ?> FCFA</strong></span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- SUIVI QUOTIDIEN -->
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Suivi Quotidien</h2>
                    <p class="card-subtitle">Évolution du lot jour après jour</p>
                </div>
                <a href="add_suivi.php?lot_id=<?php echo $lot['id']; ?>" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Ajouter un Suivi
                </a>
            </div>

            <?php if (empty($suivi)): ?>
                <div style="text-align: center; padding: 30px; color: #6b7280;">
                    <i class="fas fa-inbox" style="font-size: 32px; margin-bottom: 10px;"></i>
                    <p>Aucun suivi quotidien enregistré</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Vivantes</th>
                                <th>Mortes</th>
                                <th>Poids Moyen</th>
                                <th>Observations</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($suivi as $s): ?>
                                <tr>
                                    <td><?php echo date('d/m/Y', strtotime($s['date_suivi'])); ?></td>
                                    <td><?php echo number_format($s['quantite_vivante'] ?? 0); ?></td>
                                    <td><?php echo number_format($s['quantite_morte'] ?? 0); ?></td>
                                    <td><?php echo $s['poids_moyen'] ? number_format($s['poids_moyen'], 2) . ' kg' : '-'; ?></td>
                                    <td><?php echo htmlspecialchars($s['observations'] ?? '-'); ?></td>
                                    <td>
                                        <button class="btn btn-small btn-danger" onclick="deleteSuivi(<?php echo $s['id']; ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>
</div>

<script>
    const CSRF = '<?php echo csrfToken(); ?>';

    function deleteAliment(id) {
        if (confirm('Supprimer cet achat d\'aliment ?')) {
            window.location.href = '<?php echo BASE_URL; ?>/modules/alimentation/delete_achat.php?id=' + id + '&lot_id=' + <?php echo $lot_id; ?> + '&csrf=' + CSRF;
        }
    }
    function deleteSuivi(id) {
        if (confirm('Supprimer ce suivi ?')) {
            window.location.href = 'delete_suivi.php?id=' + id + '&lot_id=' + <?php echo $lot_id; ?> + '&csrf=' + CSRF;
        }
    }
    function deleteVente(id) {
        if (confirm('Supprimer cette vente ?')) {
            window.location.href = 'delete_vente.php?id=' + id + '&lot_id=' + <?php echo $lot_id; ?> + '&csrf=' + CSRF;
        }
    }
    function deleteDepensePerso(id) {
        if (confirm('Supprimer cette dépense ?')) {
            window.location.href = 'delete_depense_perso.php?id=' + id + '&lot_id=' + <?php echo $lot_id; ?> + '&csrf=' + CSRF;
        }
    }

    // ----- MODAL VENTE -----
    function openVenteModal() {
        document.getElementById('venteModal').style.display = 'flex';
    }
    function closeVenteModal() {
        document.getElementById('venteModal').style.display = 'none';
    }
    function calcMontantVente() {
        const qty = parseInt(document.getElementById('v_quantite').value) || 0;
        const pu  = parseFloat(document.getElementById('v_prix').value) || 0;
        const el  = document.getElementById('v_montant_preview');
        el.textContent = qty > 0 && pu > 0 ? '→ Montant : ' + (qty * pu).toLocaleString('fr-FR') + ' FCFA' : '';
    }

    // ----- MODAL DÉPENSE PERSO -----
    function openDepenseModal() {
        document.getElementById('depenseModal').style.display = 'flex';
    }
    function closeDepenseModal() {
        document.getElementById('depenseModal').style.display = 'none';
    }
    function calcMontantDepense() {
        const qty = parseFloat(document.getElementById('d_quantite').value) || 0;
        const pu  = parseFloat(document.getElementById('d_prix').value) || 0;
        const el  = document.getElementById('d_montant_preview');
        el.textContent = qty > 0 && pu > 0 ? '→ Total : ' + (qty * pu).toLocaleString('fr-FR') + ' FCFA' : '';
    }

    function confirmCloture() {
        return confirm('⚠️ Clôturer ce lot ?\n<?php echo htmlspecialchars(ucfirst($unite)); ?>s + Aliments + Dépenses diverses seront pris en compte.\nCette action est IRRÉVERSIBLE.');
    }
</script>

<!-- MODAL VENTE -->
<div id="venteModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div class="card" style="width:90%; max-width:480px;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-shopping-cart"></i> Enregistrer une Vente</h3>
        </div>
        <?php if ($lot['statut'] === 'en_cours' && $jours_eleves < $jMin): ?>
        <div style="background:#fef9c3; padding:10px 16px; font-size:13px; color:#78350f;">
            ⏳ Attention : le lot n'a que <strong><?php echo $jours_eleves; ?> jours</strong>. La vente est recommandée à partir du jour <?php echo $jMin; ?>.
        </div>
        <?php elseif ($lot['statut'] === 'en_cours' && $jMax > 0 && $jours_eleves > $jMax): ?>
        <div style="background:#fee2e2; padding:10px 16px; font-size:13px; color:#991b1b;">
            ⚠️ Le lot dépasse <?php echo $jMax; ?> jours — il est conseillé de clôturer rapidement.
        </div>
        <?php endif; ?>
        <form method="POST" action="add_vente.php">
            <input type="hidden" name="lot_id" value="<?php echo $lot['id']; ?>">
            <div class="form-group">
                <label>Date de Vente *</label>
                <input type="date" name="date_vente" required value="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="form-group">
                <label>Quantité Vendue *</label>
                <input type="number" id="v_quantite" name="quantite_vendue" min="1" max="<?php echo $vivants_actuels; ?>" required placeholder="Nb <?php echo htmlspecialchars($unite); ?>s vendus" oninput="calcMontantVente()">
                <small style="color:#6b7280;">Stock disponible : <?php echo number_format($vivants_actuels); ?> <?php echo htmlspecialchars($unite); ?>(s)</small>
            </div>
            <div class="form-group">
                <label>Prix de Vente par <?php echo htmlspecialchars($uniteMaj); ?> (FCFA) *</label>
                <input type="number" id="v_prix" name="prix_unitaire" min="1" step="1" required placeholder="Ex: 3500" oninput="calcMontantVente()">
                <small id="v_montant_preview" style="color:#16a34a; margin-top:4px; display:block; font-weight:600;"></small>
            </div>
            <div class="form-group">
                <label>Acheteur (optionnel)</label>
                <input type="text" name="acheteur" placeholder="Nom de l'acheteur">
            </div>
            <div class="form-group">
                <label>Notes (optionnel)</label>
                <textarea name="notes" placeholder="Observations..."></textarea>
            </div>
            <div style="display:flex; gap:10px;">
                <button type="submit" class="btn btn-primary" style="flex:1;"><i class="fas fa-save"></i> Enregistrer</button>
                <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeVenteModal()"><i class="fas fa-times"></i> Annuler</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL DÉPENSE PERSONNALISÉE -->
<div id="depenseModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div class="card" style="width:90%; max-width:500px; max-height:90vh; overflow-y:auto;">
        <div class="card-header" style="background:#fdf4ff; border-bottom:2px solid #d946ef;">
            <h3 class="card-title" style="color:#86198f;"><i class="fas fa-receipt"></i> Ajouter une Dépense Personnalisée</h3>
        </div>
        <form method="POST" action="add_depense_perso.php">
            <input type="hidden" name="lot_id" value="<?php echo $lot['id']; ?>">
            <div class="form-group">
                <label>Désignation de la Dépense *</label>
                <input type="text" name="nom_depense" required placeholder="Ex: Vaccin, Main d'œuvre, Litière, Électricité…" maxlength="150">
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                <div class="form-group">
                    <label>Quantité *</label>
                    <input type="number" id="d_quantite" name="quantite" min="0.01" step="0.01" required value="1" oninput="calcMontantDepense()">
                </div>
                <div class="form-group">
                    <label>Unité</label>
                    <input type="text" name="unite" placeholder="unité, flacon, sac, heure…" value="unité" maxlength="50">
                </div>
            </div>
            <div class="form-group">
                <label>Prix Unitaire (FCFA) *</label>
                <input type="number" id="d_prix" name="prix_unitaire" min="0" step="1" required placeholder="Ex: 2500" oninput="calcMontantDepense()">
                <small id="d_montant_preview" style="color:#7c3aed; margin-top:4px; display:block; font-weight:600;"></small>
            </div>
            <div class="form-group">
                <label>Date de la Dépense *</label>
                <input type="date" name="date_depense" required value="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="form-group">
                <label>Notes (optionnel)</label>
                <textarea name="notes" placeholder="Précisions…"></textarea>
            </div>
            <div style="display:flex; gap:10px;">
                <button type="submit" class="btn btn-primary" style="flex:1; background:#7c3aed;"><i class="fas fa-save"></i> Enregistrer</button>
                <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeDepenseModal()"><i class="fas fa-times"></i> Annuler</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
