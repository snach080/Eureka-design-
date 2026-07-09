<?php
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

checkLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf'] ?? '')) {
        $_SESSION['error'] = 'Action non autorisée (token CSRF invalide).';
        header('Location: index.php');
        exit();
    }

    $nom             = trim($_POST['nom'] ?? '');
    $icone           = trim($_POST['icone'] ?? '') ?: 'fa-paw';
    $unite_animal    = trim($_POST['unite_animal'] ?? '');
    $jours_min_vente = intval($_POST['jours_min_vente'] ?? 30);
    $jours_max_vente = intval($_POST['jours_max_vente'] ?? 180);

    if (empty($nom) || empty($unite_animal)) {
        $_SESSION['error'] = 'Veuillez remplir tous les champs obligatoires.';
    } elseif ($jours_max_vente > 0 && $jours_min_vente > $jours_max_vente) {
        $_SESSION['error'] = 'L\'âge minimum de vente ne peut pas être supérieur à l\'âge maximum.';
    } else {
        try {
            $stmt = $pdo->prepare('INSERT INTO especes (nom, icone, unite_animal, jours_min_vente, jours_max_vente) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$nom, $icone, $unite_animal, $jours_min_vente, $jours_max_vente]);
            $_SESSION['success'] = 'Espèce "' . $nom . '" ajoutée avec succès.';
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $_SESSION['error'] = 'Une espèce avec ce nom existe déjà.';
            } else {
                $_SESSION['error'] = 'Erreur lors de l\'ajout de l\'espèce : ' . $e->getMessage();
            }
        }
    }
}

header('Location: index.php');
exit();
