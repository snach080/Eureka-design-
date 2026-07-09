-- =============================================
-- LTARG — Plateforme de Gestion Multi-Activités
-- Schéma générique multi-espèces (v2)
-- Chaque activité d'élevage (avicole, porcin, ou toute autre espèce
-- ajoutée par l'utilisateur) est une ligne de la table `especes`.
-- Les lots, suivis, ventes sont désormais dans des tables uniques,
-- reliées à l'espèce via `espece_id`, ce qui évite de dupliquer le
-- code/la structure à chaque nouvel animal.
-- =============================================

CREATE DATABASE IF NOT EXISTS ltarg CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ltarg;

-- Table des utilisateurs
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100),
    role ENUM('admin', 'user') DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insertion d'un administrateur par défaut (password: admin123)
INSERT INTO users (username, password, full_name, role)
VALUES ('admin', '$2y$10$J.LNzR1qnQijpdVObGciRuN7seCCeBcIVUZU41oA68orFfhSSc18e', 'Admin LTARG', 'admin');

-- =============================================
-- ESPÈCES (types d'animaux gérés)
-- Table pilotée par l'utilisateur : il peut créer autant d'espèces
-- que nécessaire (volailles, porcs, lapins, poissons, etc.)
-- =============================================
CREATE TABLE IF NOT EXISTS especes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL UNIQUE,
    icone VARCHAR(255) DEFAULT 'fa-paw' COMMENT 'Classe Font Awesome pour l'icône de l'espèce (ex: fa-paw, fa-chicken, etc.)',
    unite_animal VARCHAR(30) DEFAULT 'animal' COMMENT 'Nom d’un individu au singulier (ex: poussin, porc, lapin)',
    jours_min_vente INT DEFAULT 30 COMMENT 'Âge minimum recommandé avant la vente (jours)',
    jours_max_vente INT DEFAULT 180 COMMENT 'Âge maximum recommandé avant la vente (jours)',
    actif TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Espèces par défaut, reprenant les deux activités historiques
INSERT INTO especes (id, nom, icone, unite_animal, jours_min_vente, jours_max_vente) VALUES
(1, 'Avicole', 'fa-dove', 'poussin', 35, 90),
(2, 'Porcin',  'fa-pig', 'porc',    120, 180);

-- =============================================
-- LOTS (communs à toutes les espèces)
-- =============================================
CREATE TABLE IF NOT EXISTS lots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    espece_id INT NOT NULL,
    nom_lot VARCHAR(100) NOT NULL,
    quantite_initiale INT NOT NULL,
    prix_achat_unitaire DECIMAL(10,2) DEFAULT 0 COMMENT 'Prix d’achat par animal en FCFA',
    cout_achat DECIMAL(15,2) DEFAULT 0 COMMENT 'Coût total achat (quantite * prix unitaire)',
    total_recettes DECIMAL(15,2) DEFAULT 0 COMMENT 'Total des ventes encaissées',
    total_depenses DECIMAL(15,2) DEFAULT 0 COMMENT 'Total dépenses (achat + aliments + divers)',
    benefice_net DECIMAL(15,2) DEFAULT 0 COMMENT 'Bénéfice net = recettes - dépenses',
    resultat ENUM('gain','perte','equilibre') DEFAULT NULL,
    date_debut DATE NOT NULL,
    date_fin DATE,
    statut ENUM('en_cours', 'termine') DEFAULT 'en_cours',
    poids_moyen_final DECIMAL(5, 2),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (espece_id) REFERENCES especes(id) ON DELETE CASCADE,
    INDEX idx_espece (espece_id)
);

CREATE TABLE IF NOT EXISTS suivi_quotidien (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lot_id INT NOT NULL,
    date_suivi DATE NOT NULL,
    quantite_vivante INT,
    quantite_morte INT,
    poids_moyen DECIMAL(5, 2),
    observations TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE CASCADE,
    UNIQUE KEY unique_suivi (lot_id, date_suivi)
);

CREATE TABLE IF NOT EXISTS ventes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lot_id INT NOT NULL,
    date_vente DATE NOT NULL,
    quantite_vendue INT NOT NULL,
    prix_unitaire DECIMAL(10,2) NOT NULL COMMENT 'Prix de vente par animal en FCFA',
    montant_total DECIMAL(15,2) NOT NULL,
    acheteur VARCHAR(100),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE CASCADE
);

-- =============================================
-- MODULE ALIMENTATION (partagé entre toutes les espèces)
-- =============================================
CREATE TABLE IF NOT EXISTS aliments_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom_aliment VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    unite_mesure VARCHAR(20) DEFAULT 'kg',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS aliments_achats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lot_id INT NOT NULL,
    aliment_id INT NOT NULL,
    quantite DECIMAL(10, 2) NOT NULL,
    prix_unitaire DECIMAL(10, 2) NOT NULL,
    cout_total DECIMAL(15, 2) NOT NULL,
    date_achat DATE NOT NULL,
    fournisseur VARCHAR(100),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE CASCADE,
    FOREIGN KEY (aliment_id) REFERENCES aliments_types(id) ON DELETE CASCADE,
    INDEX idx_lot (lot_id)
);

INSERT INTO aliments_types (nom_aliment, description, unite_mesure) VALUES
('Aliment Démarrage', 'Aliment de démarrage pour jeunes animaux', 'kg'),
('Aliment Croissance', 'Aliment de croissance', 'kg'),
('Aliment Finition', 'Aliment de finition avant la vente', 'kg'),
('Complément Minéral', 'Supplément minéral et vitaminé', 'kg'),
('Probiotiques', 'Probiotiques pour la santé digestive', 'litre');

-- =============================================
-- DÉPENSES PERSONNALISÉES (partagées entre toutes les espèces)
-- =============================================
CREATE TABLE IF NOT EXISTS depenses_personnalisees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lot_id INT NOT NULL,
    nom_depense VARCHAR(150) NOT NULL COMMENT 'Nom libre de la dépense (ex: Vaccin, Main d’œuvre)',
    quantite DECIMAL(10, 2) NOT NULL DEFAULT 1,
    unite VARCHAR(50) DEFAULT 'unité',
    prix_unitaire DECIMAL(10, 2) NOT NULL,
    cout_total DECIMAL(15, 2) NOT NULL,
    date_depense DATE NOT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE CASCADE,
    INDEX idx_lot (lot_id)
);
