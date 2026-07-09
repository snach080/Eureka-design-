<?php
require_once __DIR__ . '/../config/session.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title . ' - LTARG' : 'LTARG'; ?></title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container-main">
        <!-- SIDEBAR -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <img src="<?php echo BASE_URL; ?>/assets/images/logo_ltarg.png" alt="LTARG Logo" style="width: 40px; height: 40px; border-radius: 8px;">
                <div>
                    <div class="sidebar-logo">LTARG</div>
                    <div class="sidebar-title">Gestion Multi-Activités</div>
                </div>
            </div>

            <?php
            // Afficher les messages flash s'ils existent
            if (!empty($_SESSION['success'])): ?>
                <div style="background:#d1fae5;color:#065f46;border-left:4px solid #10b981;padding:10px 14px;margin:10px;border-radius:6px;font-size:13px;">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($_SESSION['success']); ?>
                </div>
            <?php unset($_SESSION['success']); endif; ?>

            <?php if (!empty($_SESSION['error'])): ?>
                <div style="background:#fee2e2;color:#991b1b;border-left:4px solid #ef4444;padding:10px 14px;margin:10px;border-radius:6px;font-size:13px;">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($_SESSION['error']); ?>
                </div>
            <?php unset($_SESSION['error']); endif; ?>

            <nav class="sidebar-menu">
                <ul style="list-style:none;margin:0;padding:0;">
                    <li class="sidebar-menu-item">
                        <a href="<?php echo BASE_URL; ?>/dashboard.php" class="sidebar-menu-link <?php echo (basename($_SERVER['PHP_SELF']) == 'dashboard.php') ? 'active' : ''; ?>">
                            <i class="fas fa-chart-line"></i>
                            <span>Tableau de Bord</span>
                        </a>
                    </li>
                </ul>
            </nav>

            <div class="sidebar-divider"></div>
            <div class="sidebar-section-title">MODULES</div>
            <nav class="sidebar-menu">
                <ul style="list-style:none;margin:0;padding:0;">
                    <?php
                    // Liste des espèces générée dynamiquement : ajouter une espèce
                    // dans modules/especes/ fait automatiquement apparaître son lien ici.
                    try {
                        require_once __DIR__ . '/../config/database.php';
                        $stmt = $pdo->query('SELECT id, nom, icone FROM especes ORDER BY nom ASC');
                        $sidebarEspeces = $stmt->fetchAll();
                    } catch (Exception $e) {
                        $sidebarEspeces = [];
                    }
                    $current_espece_id = intval($_GET['espece_id'] ?? 0);
                    foreach ($sidebarEspeces as $se):
                        $isActive = (strpos($_SERVER['PHP_SELF'], '/modules/elevage/') !== false && $current_espece_id === (int)$se['id']);
                    ?>
                    <li class="sidebar-menu-item">
                        <a href="<?php echo BASE_URL; ?>/modules/elevage/index.php?espece_id=<?php echo $se['id']; ?>" class="sidebar-menu-link <?php echo $isActive ? 'active' : ''; ?>">
                            <i class="fas <?php echo htmlspecialchars($se['icone']); ?>" style="width:20px;display:inline-block;text-align:center;margin-right:10px;"></i>
                            <span><?php echo htmlspecialchars($se['nom']); ?></span>
                        </a>
                    </li>
                    <?php endforeach; ?>
                    <li class="sidebar-menu-item">
                        <a href="<?php echo BASE_URL; ?>/modules/especes/index.php" class="sidebar-menu-link <?php echo (strpos($_SERVER['PHP_SELF'], '/modules/especes/') !== false) ? 'active' : ''; ?>">
                            <i class="fas fa-plus-circle"></i>
                            <span>Gérer les Espèces</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="<?php echo BASE_URL; ?>/modules/alimentation/" class="sidebar-menu-link <?php echo (strpos($_SERVER['PHP_SELF'], '/alimentation/') !== false) ? 'active' : ''; ?>">
                            <img src="<?php echo BASE_URL; ?>/assets/images/icon_alimentation.png" alt="Alimentation" style="width: 20px; height: 20px; margin-right: 10px;">
                            <span>Alimentation</span>
                        </a>
                    </li>
                </ul>
            </nav>

            <div class="sidebar-divider"></div>
            <div class="sidebar-section-title">RAPPORTS</div>
            <nav class="sidebar-menu">
                <ul style="list-style:none;margin:0;padding:0;">
                    <li class="sidebar-menu-item">
                        <a href="<?php echo BASE_URL; ?>/modules/alimentation/rapports.php" class="sidebar-menu-link <?php echo (basename($_SERVER['PHP_SELF']) == 'rapports.php') ? 'active' : ''; ?>">
                            <i class="fas fa-file-pdf"></i>
                            <span>Rapports & Exports</span>
                        </a>
                    </li>
                </ul>
            </nav>

            <div class="sidebar-divider"></div>
            <nav class="sidebar-menu">
                <ul style="list-style:none;margin:0;padding:0;">
                    <li class="sidebar-menu-item">
                        <a href="<?php echo BASE_URL; ?>/auth/logout.php" class="sidebar-menu-link">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Déconnexion</span>
                        </a>
                    </li>
                </ul>
            </nav>
        </aside>

        <!-- MAIN CONTENT -->
        <div class="main-content">
            <!-- HEADER -->
            <header class="header">
                <div class="header-left">
                    <h1 class="header-title"><?php echo isset($page_title) ? $page_title : 'Tableau de Bord'; ?></h1>
                </div>
                <div class="header-right">
                    <div class="user-profile">
                        <div class="user-avatar">
                            <?php echo isset($_SESSION['full_name']) ? strtoupper(substr($_SESSION['full_name'], 0, 1)) : 'A'; ?>
                        </div>
                        <div class="user-info">
                            <div class="user-name"><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?></div>
                            <div class="user-role"><?php echo ucfirst($_SESSION['role'] ?? 'user'); ?></div>
                        </div>
                    </div>
                </div>
            </header>

            <!-- CONTENU -->
            <div class="content">
