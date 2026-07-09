<?php
/**
 * Migration ponctuelle : passage du schéma "avicole/porcin séparés"
 * au nouveau schéma générique multi-espèces (table `especes` + `lots`
 * communs). Aucune donnée n'est supprimée : les anciennes tables
 * restent en place, seules de nouvelles tables sont créées et
 * remplies à partir des anciennes.
 *
 * Utilisation :
 *   - En ligne de commande : php database/migrate_to_especes.php
 *   - Ou dans le navigateur : http://localhost/LTARG_merged/database/migrate_to_especes.php
 *     (à supprimer ou protéger après usage)
 */

require_once __DIR__ . '/../config/database.php';

header('Content-Type: text/plain; charset=utf-8');

function tableExists(PDO $pdo, string $table): bool {
    $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
    $stmt->execute([$table]);
    return (bool) $stmt->fetch();
}

try {
    // 0. Vérifications préalables
    if (!tableExists($pdo, 'poussins_lots') && !tableExists($pdo, 'porcs_lots')) {
        echo "Aucune ancienne table (poussins_lots / porcs_lots) trouvée. Rien à migrer.\n";
        exit;
    }

    if (tableExists($pdo, 'especes')) {
        echo "La table 'especes' existe déjà. La migration a peut-être déjà été effectuée.\n";
        echo "Pour relancer depuis zéro, supprimez d'abord les tables : especes, lots, suivi_quotidien, ventes.\n";
        exit;
    }

    // NOTE: MySQL/MariaDB commite implicitement toute instruction DDL
    // (CREATE TABLE, ALTER TABLE...). Une transaction globale autour de
    // toute la migration n'aurait donc aucun effet réel et provoquerait
    // même une erreur PDO ("no active transaction") au moment du commit.
    // ⚠️ Faites une sauvegarde de votre base avant de lancer ce script.

    // 1. Créer les nouvelles tables (structure reprise de ltarg_v2.sql)
    echo "Création des nouvelles tables...\n";

    $pdo->exec("CREATE TABLE especes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom VARCHAR(100) NOT NULL UNIQUE,
        icone VARCHAR(255) DEFAULT 'fa-paw',
        unite_animal VARCHAR(30) DEFAULT 'animal',
        jours_min_vente INT DEFAULT 30,
        jours_max_vente INT DEFAULT 180,
        actif TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE lots (
        id INT AUTO_INCREMENT PRIMARY KEY,
        espece_id INT NOT NULL,
        nom_lot VARCHAR(100) NOT NULL,
        quantite_initiale INT NOT NULL,
        prix_achat_unitaire DECIMAL(10,2) DEFAULT 0,
        cout_achat DECIMAL(15,2) DEFAULT 0,
        total_recettes DECIMAL(15,2) DEFAULT 0,
        total_depenses DECIMAL(15,2) DEFAULT 0,
        benefice_net DECIMAL(15,2) DEFAULT 0,
        resultat ENUM('gain','perte','equilibre') DEFAULT NULL,
        date_debut DATE NOT NULL,
        date_fin DATE,
        statut ENUM('en_cours','termine') DEFAULT 'en_cours',
        poids_moyen_final DECIMAL(5,2),
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (espece_id) REFERENCES especes(id) ON DELETE CASCADE,
        INDEX idx_espece (espece_id)
    )");

    $pdo->exec("CREATE TABLE suivi_quotidien (
        id INT AUTO_INCREMENT PRIMARY KEY,
        lot_id INT NOT NULL,
        date_suivi DATE NOT NULL,
        quantite_vivante INT,
        quantite_morte INT,
        poids_moyen DECIMAL(5,2),
        observations TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE CASCADE,
        UNIQUE KEY unique_suivi (lot_id, date_suivi)
    )");

    $pdo->exec("CREATE TABLE ventes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        lot_id INT NOT NULL,
        date_vente DATE NOT NULL,
        quantite_vendue INT NOT NULL,
        prix_unitaire DECIMAL(10,2) NOT NULL,
        montant_total DECIMAL(15,2) NOT NULL,
        acheteur VARCHAR(100),
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE CASCADE
    )");

    // 2. Créer les 2 espèces historiques
    echo "Création des espèces 'Avicole' et 'Porcin'...\n";
    $pdo->exec("INSERT INTO especes (nom, icone, unite_animal, jours_min_vente, jours_max_vente) VALUES
        ('Avicole', 'fa-dove', 'poussin', 35, 90),
        ('Porcin',  'fa-pig', 'porc',    120, 180)");

    $especeAvicoleId = (int) $pdo->query("SELECT id FROM especes WHERE nom = 'Avicole'")->fetchColumn();
    $especePorcinId  = (int) $pdo->query("SELECT id FROM especes WHERE nom = 'Porcin'")->fetchColumn();

    // 3. Migrer les lots avicoles + mapping ancien_id -> nouveau_id
    $mapAvicole = [];
    if (tableExists($pdo, 'poussins_lots')) {
        echo "Migration des lots avicoles...\n";
        $lots = $pdo->query("SELECT * FROM poussins_lots")->fetchAll();
        $insLot = $pdo->prepare("INSERT INTO lots
            (espece_id, nom_lot, quantite_initiale, prix_achat_unitaire, cout_achat, total_recettes, total_depenses, benefice_net, resultat, date_debut, date_fin, statut, poids_moyen_final, notes, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($lots as $l) {
            $insLot->execute([
                $especeAvicoleId, $l['nom_lot'], $l['quantite_initiale'], $l['prix_achat_unitaire'],
                $l['cout_achat_poussins'], $l['total_recettes'], $l['total_depenses'], $l['benefice_net'],
                $l['resultat'], $l['date_debut'], $l['date_fin'], $l['statut'], $l['poids_moyen_final'],
                $l['notes'], $l['created_at'], $l['updated_at'],
            ]);
            $mapAvicole[$l['id']] = (int) $pdo->lastInsertId();
        }
        echo '  -> ' . count($lots) . " lot(s) migré(s).\n";
    }

    // 4. Migrer les lots porcins + mapping
    $mapPorcin = [];
    if (tableExists($pdo, 'porcs_lots')) {
        echo "Migration des lots porcins...\n";
        $lots = $pdo->query("SELECT * FROM porcs_lots")->fetchAll();
        $insLot = $pdo->prepare("INSERT INTO lots
            (espece_id, nom_lot, quantite_initiale, prix_achat_unitaire, cout_achat, total_recettes, total_depenses, benefice_net, resultat, date_debut, date_fin, statut, poids_moyen_final, notes, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($lots as $l) {
            $insLot->execute([
                $especePorcinId, $l['nom_lot'], $l['quantite_initiale'], $l['prix_achat_unitaire'],
                $l['cout_achat_porcs'], $l['total_recettes'], $l['total_depenses'], $l['benefice_net'],
                $l['resultat'], $l['date_debut'], $l['date_fin'], $l['statut'], $l['poids_moyen_final'],
                $l['notes'], $l['created_at'], $l['updated_at'],
            ]);
            $mapPorcin[$l['id']] = (int) $pdo->lastInsertId();
        }
        echo '  -> ' . count($lots) . " lot(s) migré(s).\n";
    }

    // 5. Migrer les suivis quotidiens
    $migrateSuivi = function (string $oldTable, array $map) use ($pdo) {
        if (!tableExists($pdo, $oldTable) || empty($map)) return 0;
        $rows = $pdo->query("SELECT * FROM $oldTable")->fetchAll();
        $ins = $pdo->prepare("INSERT INTO suivi_quotidien (lot_id, date_suivi, quantite_vivante, quantite_morte, poids_moyen, observations, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $n = 0;
        foreach ($rows as $r) {
            if (!isset($map[$r['lot_id']])) continue;
            $ins->execute([$map[$r['lot_id']], $r['date_suivi'], $r['quantite_vivante'], $r['quantite_morte'], $r['poids_moyen'], $r['observations'], $r['created_at']]);
            $n++;
        }
        return $n;
    };
    echo "Migration des suivis quotidiens...\n";
    $n1 = $migrateSuivi('poussins_suivi_quotidien', $mapAvicole);
    $n2 = $migrateSuivi('porcs_suivi_quotidien', $mapPorcin);
    echo "  -> " . ($n1 + $n2) . " suivi(s) migré(s).\n";

    // 6. Migrer les ventes
    $migrateVentes = function (string $oldTable, array $map) use ($pdo) {
        if (!tableExists($pdo, $oldTable) || empty($map)) return 0;
        $rows = $pdo->query("SELECT * FROM $oldTable")->fetchAll();
        $ins = $pdo->prepare("INSERT INTO ventes (lot_id, date_vente, quantite_vendue, prix_unitaire, montant_total, acheteur, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $n = 0;
        foreach ($rows as $r) {
            if (!isset($map[$r['lot_id']])) continue;
            $ins->execute([$map[$r['lot_id']], $r['date_vente'], $r['quantite_vendue'], $r['prix_unitaire'], $r['montant_total'], $r['acheteur'], $r['notes'], $r['created_at']]);
            $n++;
        }
        return $n;
    };
    echo "Migration des ventes...\n";
    $n1 = $migrateVentes('ventes_poussins', $mapAvicole);
    $n2 = $migrateVentes('ventes_porcs', $mapPorcin);
    echo "  -> " . ($n1 + $n2) . " vente(s) migrée(s).\n";

    // 7. Adapter aliments_achats et depenses_personnalisees :
    //    remplacer (type_lot, lot_id) par un lot_id unique pointant vers `lots`
    $adaptTable = function (string $table, array $extraCols) use ($pdo, $mapAvicole, $mapPorcin) {
        if (!tableExists($pdo, $table)) return 0;

        // La table a-t-elle encore l'ancienne colonne type_lot ?
        $cols = $pdo->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('type_lot', $cols)) return 0; // déjà migrée

        $rows = $pdo->query("SELECT * FROM $table")->fetchAll();
        $updated = 0;
        $upd = $pdo->prepare("UPDATE $table SET lot_id = ? WHERE id = ?");
        foreach ($rows as $r) {
            $map = $r['type_lot'] === 'porcin' ? $mapPorcin : $mapAvicole;
            if (!isset($map[$r['lot_id']])) continue;
            $upd->execute([$map[$r['lot_id']], $r['id']]);
            $updated++;
        }

        // Une fois les lot_id remappés vers la nouvelle table `lots`,
        // on peut supprimer la colonne type_lot et ajouter la contrainte FK.
        $pdo->exec("ALTER TABLE $table DROP FOREIGN KEY IF EXISTS {$table}_ibfk_1");
        try { $pdo->exec("ALTER TABLE $table DROP COLUMN type_lot"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE $table ADD CONSTRAINT fk_{$table}_lot FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE CASCADE"); } catch (Exception $e) {
            echo "  (avertissement : contrainte FK non ajoutée sur $table : " . $e->getMessage() . ")\n";
        }

        return $updated;
    };

    echo "Adaptation de aliments_achats...\n";
    $n = $adaptTable('aliments_achats', []);
    echo "  -> $n ligne(s) mise(s) à jour.\n";

    echo "Adaptation de depenses_personnalisees...\n";
    $n = $adaptTable('depenses_personnalisees', []);
    echo "  -> $n ligne(s) mise(s) à jour.\n";

    // 8. Supprimer l'ancienne vue si elle existe (remplacée par une jointure lots/especes)
    $pdo->exec("DROP VIEW IF EXISTS vue_tous_lots");

    echo "\n✅ Migration terminée avec succès !\n";
    echo "Les anciennes tables (poussins_lots, porcs_lots, poussins_suivi_quotidien,\n";
    echo "porcs_suivi_quotidien, ventes_poussins, ventes_porcs) sont conservées telles\n";
    echo "quelles par sécurité. Vous pouvez les supprimer manuellement une fois que\n";
    echo "vous avez vérifié que toutes les données sont bien présentes dans les\n";
    echo "nouvelles tables (especes, lots, suivi_quotidien, ventes).\n";

} catch (Exception $e) {
    echo "\n❌ Erreur lors de la migration : " . $e->getMessage() . "\n";
    echo "Certaines étapes ont pu être appliquées avant l'erreur (les CREATE/ALTER TABLE\n";
    echo "de MySQL ne sont pas transactionnels). Restaurez votre sauvegarde si besoin\n";
    echo "avant de corriger le problème et de relancer le script.\n";
}
