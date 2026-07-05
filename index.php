<?php
// ================================================
//  index.php — Page d'accueil
//  Affiche tous les artisans + mini recherche
// ================================================

require_once 'config.php';

// Redirige vers la landing page si pas connecté
if (!estConnecte()) {
    header('Location: /MondeDesArtisans/accueil.php');
    exit;
}

// Récupère toutes les catégories pour le filtre
$categories = $pdo->query("SELECT * FROM categories ORDER BY nom")->fetchAll();

// Récupère les artisans avec leur note moyenne
$sql = "
    SELECT a.*, u.nom AS artisan_nom, c.nom AS categorie_nom, c.icone,
           ROUND(AVG(av.note), 1) AS note_moyenne,
           COUNT(av.id) AS nb_avis
    FROM artisans a
    JOIN users u      ON u.id = a.user_id
    JOIN categories c ON c.id = a.categorie_id
    LEFT JOIN avis av ON av.artisan_id = a.id
    GROUP BY a.id
    ORDER BY a.id DESC
";
$artisans = $pdo->query($sql)->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ArtiLink — Accueil</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
</head>
<body>

<?php include 'navbar.php'; ?>

<!-- Hero -->
<div class="hero">
    <h1>Trouvez l'artisan qu'il vous faut</h1>
    <p>Coiffeurs, couturiers, menuisiers... tous vos artisans locaux</p>
    <form class="hero-recherche" action="recherche.php" method="GET">
        <input type="text" name="q" placeholder="Coiffeur, couturier...">
        <select name="categorie">
            <option value="">Toutes catégories</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat['id'] ?>"><?= e($cat['nom']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="ville" placeholder="Ville">
        <button type="submit" class="btn-primary">Rechercher</button>
    </form>
</div>

<!-- Grille artisans -->
<div class="container">
    <p class="section-titre">Nos artisans</p>
    <?php if (empty($artisans)): ?>
        <div class="vide">Aucun artisan pour le moment.</div>
    <?php else: ?>
        <div class="grille">
            <?php foreach ($artisans as $a): ?>
                <a href="profil.php?id=<?= $a['id'] ?>" class="carte-artisan">
                    <div class="carte-entete"><?= $a['icone'] ?></div>
                    <div class="carte-corps">
                        <div class="carte-nom"><?= e($a['artisan_nom']) ?></div>
                        <div class="carte-meta">
                            <?php if ($a['note_moyenne']): ?>
                                <span class="etoiles">★</span>
                                <?= $a['note_moyenne'] ?> (<?= $a['nb_avis'] ?> avis) ·
                            <?php endif; ?>
                            <?= e($a['ville'] ?: 'Localisation non renseignée') ?>
                        </div>
                        <span class="carte-tag"><?= e($a['categorie_nom']) ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

</body>
</html>