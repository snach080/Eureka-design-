<?php
$page_title = 'Gestion des Espèces';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

try {
    $especes = $pdo->query("
        SELECT e.*,
               COUNT(DISTINCT l.id) AS nb_lots,
               COUNT(DISTINCT CASE WHEN l.statut = 'en_cours' THEN l.id END) AS nb_lots_actifs
        FROM especes e
        LEFT JOIN lots l ON l.espece_id = e.id
        GROUP BY e.id
        ORDER BY e.nom ASC
    ")->fetchAll();
} catch (Exception $e) {
    $especes = [];
    $error = "Erreur lors de la récupération des espèces : " . $e->getMessage();
}

// Suggestions d'icônes Font Awesome rapides
$iconSuggestions = ['fa-dove', 'fa-pig', 'fa-cow', 'fa-goat', 'fa-sheep', 'fa-rabbit', 'fa-fish', 'fa-bee', 'fa-duck', 'fa-turkey', 'fa-horse', 'fa-paw', 'fa-feather'];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Gestion des Espèces</h2>
            <p class="card-subtitle">Ajoutez et gérez les types d'animaux suivis dans LTARG</p>
        </div>
        <button class="btn btn-primary" onclick="openAddEspeceModal()">
            <i class="fas fa-plus"></i> Ajouter une Espèce
        </button>
    </div>

    <?php if (!empty($error)): ?>
        <div style="background-color:#fee2e2;color:#991b1b;padding:12px 16px;border-radius:6px;margin-bottom:16px;">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <div class="grid grid-3">
        <?php if (empty($especes)): ?>
            <p style="color:#6b7280;padding:20px;">Aucune espèce enregistrée pour le moment.</p>
        <?php endif; ?>

        <?php foreach ($especes as $esp): ?>
            <div class="card" style="margin:0;">
                <div style="display:flex;align-items:center;gap:14px;margin-bottom:14px;">
                    <div style="font-size:36px;line-height:1;"><i class="fas <?php echo htmlspecialchars($esp['icone']); ?>" style="color:#3b82f6;"></i></div>
                    <div>
                        <div style="font-weight:700;font-size:16px;"><?php echo htmlspecialchars($esp['nom']); ?></div>
                        <div style="font-size:12px;color:#6b7280;">Unité : <?php echo htmlspecialchars($esp['unite_animal']); ?></div>
                    </div>
                </div>

                <div style="display:flex;gap:10px;margin-bottom:14px;">
                    <div style="flex:1;background:#f8fafc;border-radius:8px;padding:8px;text-align:center;">
                        <div style="font-size:20px;font-weight:700;color:#1e3a8a;"><?php echo (int)$esp['nb_lots_actifs']; ?></div>
                        <div style="font-size:11px;color:#6b7280;">Lots actifs</div>
                    </div>
                    <div style="flex:1;background:#f8fafc;border-radius:8px;padding:8px;text-align:center;">
                        <div style="font-size:20px;font-weight:700;color:#374151;"><?php echo (int)$esp['nb_lots']; ?></div>
                        <div style="font-size:11px;color:#6b7280;">Lots au total</div>
                    </div>
                </div>

                <div style="display:flex;gap:8px;margin-bottom:8px;">
                    <a href="<?php echo BASE_URL; ?>/modules/elevage/index.php?espece_id=<?php echo $esp['id']; ?>" class="btn btn-small btn-info" style="flex:1;text-align:center;">
                        <i class="fas fa-eye"></i> Ouvrir
                    </a>
                    <button class="btn btn-small btn-secondary" onclick='openEditEspeceModal(<?php echo json_encode($esp); ?>)'>
                        <i class="fas fa-edit"></i>
                    </button>
                    <?php if (isAdmin()): ?>
                    <button class="btn btn-small btn-danger" onclick="deleteEspece(<?php echo $esp['id']; ?>, <?php echo (int)$esp['nb_lots']; ?>)">
                        <i class="fas fa-trash"></i>
                    </button>
                    <?php endif; ?>
                </div>
                <div style="display:flex;gap:8px;">
                    <a href="<?php echo BASE_URL; ?>/modules/alimentation/index.php?espece_id=<?php echo $esp['id']; ?>" class="btn btn-small btn-secondary" style="flex:1;text-align:center;">
                        <i class="fas fa-drumstick-bite"></i> Alimentation
                    </a>
                    <a href="<?php echo BASE_URL; ?>/modules/alimentation/rapports.php?espece_id=<?php echo $esp['id']; ?>" class="btn btn-small btn-secondary" style="flex:1;text-align:center;">
                        <i class="fas fa-file-pdf"></i> Rapports
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- MODAL AJOUTER ESPÈCE -->
<div id="addEspeceModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:1000;align-items:center;justify-content:center;">
    <div class="card" style="width:90%;max-width:480px;">
        <div class="card-header">
            <h3 class="card-title">Ajouter une Nouvelle Espèce</h3>
        </div>
        <form method="POST" action="<?php echo BASE_URL; ?>/modules/especes/add.php">
            <input type="hidden" name="csrf" value="<?php echo csrfToken(); ?>">

            <div class="form-group">
                <label for="nom">Nom de l'Espèce *</label>
                <input type="text" id="nom" name="nom" placeholder="Ex: Caprin, Lapin, Poisson..." required maxlength="100">
            </div>

            <div class="form-group">
                <label for="icone">Icône (classe Font Awesome)</label>
                <input type="text" id="icone" name="icone" placeholder="fa-paw" maxlength="50" value="fa-paw">
                <div style="margin-top:6px;">
                    <?php foreach ($iconSuggestions as $icon): ?>
                        <button type="button" onclick="document.getElementById('icone').value='<?php echo htmlspecialchars($icon); ?>'" style="font-size:16px;border:1px solid #e2e8f0;background:#fff;border-radius:6px;padding:6px 10px;margin:2px;cursor:pointer;" title="<?php echo htmlspecialchars($icon); ?>"><i class="fas <?php echo htmlspecialchars($icon); ?>"></i></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-group">
                <label for="unite_animal">Nom d'un individu (singulier) *</label>
                <input type="text" id="unite_animal" name="unite_animal" placeholder="Ex: chèvre, lapin, poisson" required maxlength="30">
            </div>

            <div class="form-group" style="display:flex;gap:10px;">
                <div style="flex:1;">
                    <label for="jours_min_vente">Âge min. avant vente (jours)</label>
                    <input type="number" id="jours_min_vente" name="jours_min_vente" min="0" value="30">
                </div>
                <div style="flex:1;">
                    <label for="jours_max_vente">Âge max. recommandé (jours)</label>
                    <input type="number" id="jours_max_vente" name="jours_max_vente" min="0" value="180">
                </div>
            </div>

            <div style="display:flex;gap:10px;">
                <button type="submit" class="btn btn-primary" style="flex:1;"><i class="fas fa-save"></i> Enregistrer</button>
                <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeAddEspeceModal()"><i class="fas fa-times"></i> Annuler</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL ÉDITER ESPÈCE -->
<div id="editEspeceModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:1000;align-items:center;justify-content:center;">
    <div class="card" style="width:90%;max-width:480px;">
        <div class="card-header">
            <h3 class="card-title">Modifier l'Espèce</h3>
        </div>
        <form method="POST" action="<?php echo BASE_URL; ?>/modules/especes/edit.php" id="editEspeceForm">
            <input type="hidden" name="csrf" value="<?php echo csrfToken(); ?>">
            <input type="hidden" name="id" id="edit_id">

            <div class="form-group">
                <label for="edit_nom">Nom de l'Espèce *</label>
                <input type="text" id="edit_nom" name="nom" required maxlength="100">
            </div>

            <div class="form-group">
                <label for="edit_icone">Icône (classe Font Awesome)</label>
                <input type="text" id="edit_icone" name="icone" maxlength="50">
            </div>

            <div class="form-group">
                <label for="edit_unite_animal">Nom d'un individu (singulier) *</label>
                <input type="text" id="edit_unite_animal" name="unite_animal" required maxlength="30">
            </div>

            <div class="form-group" style="display:flex;gap:10px;">
                <div style="flex:1;">
                    <label for="edit_jours_min_vente">Âge min. avant vente (jours)</label>
                    <input type="number" id="edit_jours_min_vente" name="jours_min_vente" min="0">
                </div>
                <div style="flex:1;">
                    <label for="edit_jours_max_vente">Âge max. recommandé (jours)</label>
                    <input type="number" id="edit_jours_max_vente" name="jours_max_vente" min="0">
                </div>
            </div>

            <div style="display:flex;gap:10px;">
                <button type="submit" class="btn btn-primary" style="flex:1;"><i class="fas fa-save"></i> Enregistrer</button>
                <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeEditEspeceModal()"><i class="fas fa-times"></i> Annuler</button>
            </div>
        </form>
    </div>
</div>

<script>
    const CSRF = '<?php echo csrfToken(); ?>';

    function openAddEspeceModal() { document.getElementById('addEspeceModal').style.display = 'flex'; }
    function closeAddEspeceModal() { document.getElementById('addEspeceModal').style.display = 'none'; }

    function openEditEspeceModal(esp) {
        document.getElementById('edit_id').value = esp.id;
        document.getElementById('edit_nom').value = esp.nom;
        document.getElementById('edit_icone').value = esp.icone;
        document.getElementById('edit_unite_animal').value = esp.unite_animal;
        document.getElementById('edit_jours_min_vente').value = esp.jours_min_vente;
        document.getElementById('edit_jours_max_vente').value = esp.jours_max_vente;
        document.getElementById('editEspeceModal').style.display = 'flex';
    }
    function closeEditEspeceModal() { document.getElementById('editEspeceModal').style.display = 'none'; }

    function deleteEspece(id, nbLots) {
        let msg = 'Êtes-vous sûr de vouloir supprimer cette espèce ?';
        if (nbLots > 0) {
            msg += '\n\nATTENTION : ' + nbLots + ' lot(s) associé(s) seront également supprimés définitivement (ventes, suivis, achats compris).';
        }
        if (confirm(msg)) {
            window.location.href = '<?php echo BASE_URL; ?>/modules/especes/delete.php?id=' + id + '&csrf=' + CSRF;
        }
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
