<?php
if (!function_exists('estConnecte')) {
    require_once __DIR__ . '/config.php';
}
?>
<nav class="navbar">
    <a href="/MondeDesArtisans/index.php" class="logo">Arti<span>Link</span></a>

    <div class="nav-liens">
        <a href="/MondeDesArtisans/index.php">Accueil</a>
        <a href="/MondeDesArtisans/recherche.php">Rechercher</a>

        <?php if (estConnecte()): ?>
            <a href="/MondeDesArtisans/messages.php">💬 Messages</a>
            <?php if (estArtisan()): ?>
                <a href="/MondeDesArtisans/dashboard.php">Mon espace</a>
            <?php endif; ?>
            <?php if ($_SESSION['role'] === 'admin'): ?>
                 <a href="/MondeDesArtisans/admin.php">⚙️ Admin</a>
            <?php endif; ?>
            <span class="nav-user">👋 <?= e($_SESSION['nom']) ?></span>
            <a href="/MondeDesArtisans/deconnexion.php" class="btn-outline">Déconnexion</a>
        <?php else: ?>
            <a href="/MondeDesArtisans/connexion.php">Connexion</a>
            <a href="/MondeDesArtisans/inscription.php" class="btn-primary">S'inscrire</a>
        <?php endif; ?>
    </div>
</nav>