<?php
require_once 'config.php';

$categories = $pdo->query("SELECT * FROM categories ORDER BY nom")->fetchAll();

$q         = trim($_GET['q']          ?? '');
$categorie = (int)($_GET['categorie'] ?? 0);
$ville     = trim($_GET['ville']      ?? '');

$sql    = "
    SELECT a.*, u.nom AS artisan_nom, c.nom AS categorie_nom, c.icone,
           ROUND(AVG(av.note), 1) AS note_moyenne,
           COUNT(av.id) AS nb_avis
    FROM artisans a
    JOIN users u      ON u.id = a.user_id
    JOIN categories c ON c.id = a.categorie_id
    LEFT JOIN avis av ON av.artisan_id = a.id
    WHERE 1=1
";
$params = [];

if ($q !== '') {
    $sql .= " AND (u.nom LIKE ? OR c.nom LIKE ? OR a.bio LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($categorie > 0) {
    $sql .= " AND a.categorie_id = ?";
    $params[] = $categorie;
}
if ($ville !== '') {
    $sql .= " AND a.ville LIKE ?";
    $params[] = "%$ville%";
}

$sql .= " GROUP BY a.id ORDER BY note_moyenne DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$artisans = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recherche — ArtiLink</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
</head>
<body>

<?php include 'navbar.php'; ?>

<!-- Barre de recherche -->
<div style="background:#f5f5f0;padding:20px 24px;border-bottom:1px solid #e0e0d8;">
    <form class="hero-recherche" action="/MondeDesArtisans/recherche.php" method="GET"
          style="justify-content:flex-start;max-width:700px;margin:0;">
        <input type="text" name="q"
               placeholder="Coiffeur, couturier..."
               value="<?= e($q) ?>">
        <select name="categorie">
            <option value="">Toutes catégories</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat['id'] ?>"
                    <?= $cat['id'] == $categorie ? 'selected' : '' ?>>
                    <?= e($cat['icone']) ?> <?= e($cat['nom']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="ville"
               placeholder="Ville"
               value="<?= e($ville) ?>">
        <button type="submit" class="btn-primary">Rechercher</button>
    </form>
</div>

<div class="container">
    <p class="section-titre">
        <?php if ($q || $categorie || $ville): ?>
            <?= count($artisans) ?> résultat(s) trouvé(s)
        <?php else: ?>
            Tous les artisans
        <?php endif; ?>
    </p>

    <?php if (empty($artisans)): ?>
        <div class="vide">
            Aucun artisan trouvé.<br>
            <a href="/MondeDesArtisans/recherche.php" style="font-size:14px;">
                Voir tous les artisans
            </a>
        </div>
    <?php else: ?>
        <div class="grille">
            <?php foreach ($artisans as $a): ?>
                <a href="/MondeDesArtisans/profil.php?id=<?= $a['id'] ?>" class="carte-artisan">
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