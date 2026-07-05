<?php
require_once 'config.php';
requiertArtisan();

$artisan_id = $_SESSION['artisan_id'];
$erreur     = '';
$succes     = '';
$mode_edit  = false;
$service_edit = null;

// ------------------------------------------------
//  Suppression
// ------------------------------------------------
if (isset($_GET['supprimer'])) {
    $sid = (int)$_GET['supprimer'];
    $stmt = $pdo->prepare("SELECT id, photo FROM services WHERE id = ? AND artisan_id = ?");
    $stmt->execute([$sid, $artisan_id]);
    $s = $stmt->fetch();
    if ($s) {
        if ($s['photo'] && file_exists(__DIR__ . '/uploads/' . $s['photo'])) {
            unlink(__DIR__ . '/uploads/' . $s['photo']);
        }
        $pdo->prepare("DELETE FROM services WHERE id = ?")->execute([$sid]);
        $succes = "Service supprimé.";
    }
}

// ------------------------------------------------
//  Mode édition — charge le service à modifier
// ------------------------------------------------
if (isset($_GET['modifier'])) {
    $sid = (int)$_GET['modifier'];
    $stmt = $pdo->prepare("SELECT * FROM services WHERE id = ? AND artisan_id = ?");
    $stmt->execute([$sid, $artisan_id]);
    $service_edit = $stmt->fetch();
    if ($service_edit) $mode_edit = true;
}

// ------------------------------------------------
//  Sauvegarde modification
// ------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['modifier_service'])) {
    $sid         = (int)$_POST['service_id'];
    $titre       = trim($_POST['titre']       ?? '');
    $description = trim($_POST['description'] ?? '');
    $prix        = (float)($_POST['prix']     ?? 0);

    if (empty($titre)) {
        $erreur = "Le titre est obligatoire.";
    } else {
        // Vérif appartenance
        $stmt = $pdo->prepare("SELECT photo FROM services WHERE id = ? AND artisan_id = ?");
        $stmt->execute([$sid, $artisan_id]);
        $ancien = $stmt->fetch();

        if ($ancien) {
            $photo = $ancien['photo'];

            if (!empty($_FILES['photo']['name'])) {
                $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg','jpeg','png','webp'])) {
                    if ($_FILES['photo']['size'] <= 2 * 1024 * 1024) {
                        // Supprime l'ancienne photo
                        if ($photo && file_exists(__DIR__ . '/uploads/' . $photo)) {
                            unlink(__DIR__ . '/uploads/' . $photo);
                        }
                        $photo = 'service_' . $artisan_id . '_' . time() . '.' . $ext;
                        move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/uploads/' . $photo);
                    } else { $erreur = "Photo max 2 Mo."; }
                } else { $erreur = "Format invalide (jpg, png, webp)."; }
            }

            if (!$erreur) {
                $pdo->prepare("UPDATE services SET titre=?, description=?, prix=?, photo=? WHERE id=?")
                    ->execute([$titre, $description, $prix, $photo, $sid]);
                $succes = "Service modifié avec succès !";
                $mode_edit = false;
            }
        }
    }
}

// ------------------------------------------------
//  Ajout d'un service
// ------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter_service'])) {
    $titre       = trim($_POST['titre']       ?? '');
    $description = trim($_POST['description'] ?? '');
    $prix        = (float)($_POST['prix']     ?? 0);
    $photo       = '';

    if (empty($titre)) {
        $erreur = "Le titre est obligatoire.";
    } else {
        if (!empty($_FILES['photo']['name'])) {
            $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','webp']) && $_FILES['photo']['size'] <= 2*1024*1024) {
                $photo = 'service_' . $artisan_id . '_' . time() . '.' . $ext;
                move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/uploads/' . $photo);
            } else {
                $erreur = "Photo invalide (jpg/png/webp, max 2Mo).";
            }
        }
        if (!$erreur) {
            $pdo->prepare("INSERT INTO services (artisan_id, titre, description, prix, photo) VALUES (?,?,?,?,?)")
                ->execute([$artisan_id, $titre, $description, $prix, $photo]);
            $succes = "Service ajouté !";
        }
    }
}

// Liste à jour
$stmt = $pdo->prepare("SELECT * FROM services WHERE artisan_id = ? ORDER BY id DESC");
$stmt->execute([$artisan_id]);
$services = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes services</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container" style="max-width:700px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;">
        <h2><?= $mode_edit ? '✏️ Modifier le service' : 'Mes services' ?></h2>
        <a href="dashboard.php" class="btn-outline">← Retour</a>
    </div>

    <?php if ($succes): ?>
        <div class="alerte alerte-succes"><?= e($succes) ?></div>
    <?php endif; ?>
    <?php if ($erreur): ?>
        <div class="alerte alerte-erreur"><?= e($erreur) ?></div>
    <?php endif; ?>

    <!-- FORMULAIRE AJOUT ou MODIFICATION -->
    <div class="auth-card" style="margin-bottom:32px;">
        <?php if ($mode_edit && $service_edit): ?>
            <!-- Mode modification -->
            <h3 style="margin-bottom:18px;font-size:16px;">✏️ Modifier : <?= e($service_edit['titre']) ?></h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="service_id" value="<?= $service_edit['id'] ?>">

                <div class="champ">
                    <label>Titre du service *</label>
                    <input type="text" name="titre"
                           value="<?= e($service_edit['titre']) ?>" required>
                </div>
                <div class="champ">
                    <label>Description</label>
                    <textarea name="description"><?= e($service_edit['description']) ?></textarea>
                </div>
                <div class="champ">
                    <label>Prix (FCFA)</label>
                    <input type="number" name="prix" min="0" step="100"
                           value="<?= $service_edit['prix'] ?>">
                </div>
                <div class="champ">
                    <label>Nouvelle photo (laisser vide pour garder l'actuelle)</label>
                    <?php if ($service_edit['photo']): ?>
                        <img src="/MondeDesArtisans/uploads/<?= e($service_edit['photo']) ?>"
                             style="width:120px;height:80px;object-fit:cover;border-radius:6px;margin-bottom:8px;display:block;">
                    <?php endif; ?>
                    <input type="file" name="photo" accept="image/*">
                </div>
                <div style="display:flex;gap:10px;">
                    <button type="submit" name="modifier_service" class="btn-primary">
                        💾 Enregistrer
                    </button>
                    <a href="mes_services.php" class="btn-outline">Annuler</a>
                </div>
            </form>

        <?php else: ?>
            <!-- Mode ajout -->
            <h3 style="margin-bottom:18px;font-size:16px;">➕ Ajouter un service</h3>
            <form method="POST" enctype="multipart/form-data">
                <div class="champ">
                    <label>Titre du service *</label>
                    <input type="text" name="titre" placeholder="Ex : Tresse africaine...">
                </div>
                <div class="champ">
                    <label>Description</label>
                    <textarea name="description" placeholder="Décris ce que tu proposes..."></textarea>
                </div>
                <div class="champ">
                    <label>Prix (FCFA)</label>
                    <input type="number" name="prix" placeholder="Ex : 5000" min="0" step="100">
                </div>
                <div class="champ">
                    <label>Photo de la prestation</label>
                    <input type="file" name="photo" accept="image/*">
                    <small style="color:#999;font-size:12px;">JPG, PNG · Max 2 Mo</small>
                </div>
                <button type="submit" name="ajouter_service" class="btn-primary">
                    + Ajouter
                </button>
            </form>
        <?php endif; ?>
    </div>

    <!-- LISTE DES SERVICES -->
    <p class="section-titre">Mes services (<?= count($services) ?>)</p>

    <?php if (empty($services)): ?>
        <div class="vide">Aucun service. Ajoutes-en un !</div>
    <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:16px;">
            <?php foreach ($services as $s): ?>
                <div class="service-carte" style="flex-direction:column;gap:10px;">
                    <?php if ($s['photo']): ?>
                        <img src="/MondeDesArtisans/uploads/<?= e($s['photo']) ?>"
                             style="width:100%;max-height:180px;object-fit:cover;border-radius:8px;">
                    <?php endif; ?>
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">
                        <div>
                            <div class="service-titre"><?= e($s['titre']) ?></div>
                            <div style="font-size:13px;color:#777;margin-top:4px;">
                                <?= e($s['description']) ?>
                            </div>
                        </div>
                        <div style="text-align:right;flex-shrink:0;">
                            <div class="service-prix" style="margin-bottom:8px;">
                                <?= number_format($s['prix'], 0, ',', ' ') ?> FCFA
                            </div>
                            <div style="display:flex;gap:6px;justify-content:flex-end;">
                                <a href="mes_services.php?modifier=<?= $s['id'] ?>"
                                   class="btn-outline" style="font-size:12px;padding:5px 10px;">
                                   ✏️ Modifier
                                </a>
                                <a href="mes_services.php?supprimer=<?= $s['id'] ?>"
                                   class="btn-danger" style="font-size:12px;padding:5px 10px;"
                                   onclick="return confirm('Supprimer ce service ?')">
                                   🗑️ Supprimer
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>