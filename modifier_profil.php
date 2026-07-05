<?php
require_once 'config.php';
requiertArtisan();

$artisan_id = $_SESSION['artisan_id'];
$erreur     = '';
$succes     = '';

$stmt = $pdo->prepare("
    SELECT a.*, u.nom, u.email
    FROM artisans a
    JOIN users u ON u.id = a.user_id
    WHERE a.id = ?
");
$stmt->execute([$artisan_id]);
$artisan = $stmt->fetch();

$categories = $pdo->query("SELECT * FROM categories ORDER BY nom")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nom          = trim($_POST['nom']           ?? '');
    $ville        = trim($_POST['ville']         ?? '');
    $telephone    = trim($_POST['telephone']     ?? '');
    $bio          = trim($_POST['bio']           ?? '');
    $categorie_id = (int)($_POST['categorie_id'] ?? 1);

    if (empty($nom)) {
        $erreur = "Le nom est obligatoire.";
    } else {

        $photo = $artisan['photo'];

        if (!empty($_FILES['photo']['name'])) {
            $extension     = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
            $extensions_ok = ['jpg', 'jpeg', 'png', 'webp'];

            if (!in_array($extension, $extensions_ok)) {
                $erreur = "Photo invalide. Formats acceptés : jpg, png, webp.";
            } elseif ($_FILES['photo']['size'] > 2 * 1024 * 1024) {
                $erreur = "La photo ne doit pas dépasser 2 Mo.";
            } else {
                $nouveau_nom = 'artisan_' . $artisan_id . '_' . time() . '.' . $extension;
                // Chemin absolu — corrige l'erreur "No such file or directory"
                move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/uploads/' . $nouveau_nom);
                $photo = $nouveau_nom;
            }
        }

        if (!$erreur) {
            $stmt = $pdo->prepare("UPDATE users SET nom = ? WHERE id = ?");
            $stmt->execute([$nom, $_SESSION['user_id']]);

            $stmt = $pdo->prepare("
                UPDATE artisans
                SET ville = ?, telephone = ?, bio = ?, categorie_id = ?, photo = ?
                WHERE id = ?
            ");
            $stmt->execute([$ville, $telephone, $bio, $categorie_id, $photo, $artisan_id]);

            $_SESSION['nom'] = $nom;
            $succes = "Profil mis à jour avec succès !";

            $stmt = $pdo->prepare("
                SELECT a.*, u.nom, u.email
                FROM artisans a
                JOIN users u ON u.id = a.user_id
                WHERE a.id = ?
            ");
            $stmt->execute([$artisan_id]);
            $artisan = $stmt->fetch();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier mon profil</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container-sm" style="max-width:580px;">

    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;">
        <h2>Modifier mon profil</h2>
        <a href="dashboard.php" class="btn-outline">← Retour</a>
    </div>

    <?php if ($succes): ?>
        <div class="alerte alerte-succes"><?= e($succes) ?></div>
    <?php endif; ?>
    <?php if ($erreur): ?>
        <div class="alerte alerte-erreur"><?= e($erreur) ?></div>
    <?php endif; ?>

    <div class="auth-card">
        <form method="POST" enctype="multipart/form-data">

            <div class="champ">
                <label>Nom complet</label>
                <input type="text" name="nom"
                       value="<?= e($artisan['nom']) ?>" required>
            </div>

            <div class="champ">
                <label>Catégorie de métier</label>
                <select name="categorie_id">
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>"
                            <?= $cat['id'] == $artisan['categorie_id'] ? 'selected' : '' ?>>
                            <?= e($cat['icone']) ?> <?= e($cat['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="champ">
                <label>Ville</label>
                <input type="text" name="ville"
                       placeholder="Ex : Lomé"
                       value="<?= e($artisan['ville']) ?>">
            </div>

            <div class="champ">
                <label>Téléphone</label>
                <input type="text" name="telephone"
                       placeholder="Ex : +228 90 00 00 00"
                       value="<?= e($artisan['telephone']) ?>">
            </div>

            <div class="champ">
                <label>Présentation (bio)</label>
                <textarea name="bio"
                          placeholder="Décris ton métier, ton expérience..."><?= e($artisan['bio']) ?></textarea>
            </div>

            <div class="champ">
                <label>Photo de profil</label>
                <?php if ($artisan['photo']): ?>
                    <div style="margin-bottom:10px;">
                        <img src="/MondeDesArtisans/uploads/<?= e($artisan['photo']) ?>"
                             style="width:70px;height:70px;border-radius:50%;object-fit:cover;border:2px solid #e0e0d8;">
                    </div>
                <?php endif; ?>
                <input type="file" name="photo" accept="image/*">
                <small style="color:#999;font-size:12px;">JPG, PNG ou WebP · Max 2 Mo</small>
            </div>

            <button type="submit" class="btn-primary btn-block">
                Enregistrer les modifications
            </button>

        </form>
    </div>

</div>

</body>
</html>