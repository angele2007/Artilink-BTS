<?php
require_once 'config.php';

$id = (int)($_GET['id'] ?? 0);
if ($id === 0) {
    header('Location: /MondeDesArtisans/index.php');
    exit;
}

// Profil artisan
$stmt = $pdo->prepare("
    SELECT a.*, u.nom, u.email, c.nom AS categorie_nom, c.icone
    FROM artisans a
    JOIN users u      ON u.id = a.user_id
    JOIN categories c ON c.id = a.categorie_id
    WHERE a.id = ?
");
$stmt->execute([$id]);
$artisan = $stmt->fetch();

if (!$artisan) {
    header('Location: /MondeDesArtisans/index.php');
    exit;
}

// Services
$stmt = $pdo->prepare("SELECT * FROM services WHERE artisan_id = ?");
$stmt->execute([$id]);
$services = $stmt->fetchAll();

// Avis
$stmt = $pdo->prepare("
    SELECT av.*, u.nom AS client_nom
    FROM avis av
    JOIN users u ON u.id = av.user_id
    WHERE av.artisan_id = ?
    ORDER BY av.created_at DESC
");
$stmt->execute([$id]);
$avis = $stmt->fetchAll();

$note_moyenne = $avis
    ? round(array_sum(array_column($avis, 'note')) / count($avis), 1)
    : null;

// Traitement avis
$erreur_avis = '';
$succes_avis = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter_avis'])) {
    if (!estConnecte()) {
        header('Location: /MondeDesArtisans/connexion.php');
        exit;
    }
    $note        = (int)($_POST['note'] ?? 0);
    $commentaire = trim($_POST['commentaire'] ?? '');

    if ($note < 1 || $note > 5) {
        $erreur_avis = "Choisis une note entre 1 et 5.";
    } elseif (empty($commentaire)) {
        $erreur_avis = "Écris un commentaire.";
    } else {
        $stmt = $pdo->prepare("SELECT id FROM avis WHERE artisan_id = ? AND user_id = ?");
        $stmt->execute([$id, $_SESSION['user_id']]);
        if ($stmt->fetch()) {
            $erreur_avis = "Tu as déjà laissé un avis pour cet artisan.";
        } else {
            $stmt = $pdo->prepare("INSERT INTO avis (artisan_id, user_id, note, commentaire) VALUES (?, ?, ?, ?)");
            $stmt->execute([$id, $_SESSION['user_id'], $note, $commentaire]);
            header('Location: /MondeDesArtisans/profil.php?id=' . $id);
            exit;
        }
    }
}

// Traitement message
$erreur_msg = '';
$succes_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['envoyer_message'])) {
    if (!estConnecte()) {
        header('Location: /MondeDesArtisans/connexion.php');
        exit;
    }
    $contenu = trim($_POST['contenu'] ?? '');
    if (empty($contenu)) {
        $erreur_msg = "Écris un message avant d'envoyer.";
    } else {
        $stmt = $pdo->prepare("INSERT INTO messages (expediteur_id, destinataire_id, contenu) VALUES (?, ?, ?)");
        $stmt->execute([$_SESSION['user_id'], $artisan['user_id'], $contenu]);
        $succes_msg = "Message envoyé à " . $artisan['nom'] . " !";
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($artisan['nom']) ?> — ArtiLink</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
    <style>
        .lightbox {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.88);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        .lightbox.active { display: flex; }
        .lightbox img { max-width: 90vw; max-height: 90vh; border-radius: 10px; }
        .lightbox-close {
            position: absolute;
            top: 20px; right: 28px;
            color: #fff; font-size: 36px;
            cursor: pointer;
        }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<!-- Lightbox -->
<div class="lightbox" id="lightbox" onclick="document.getElementById('lightbox').classList.remove('active')">
    <span class="lightbox-close">✕</span>
    <img id="lightbox-img" src="" alt="Photo agrandie">
</div>

<!-- En-tête profil -->
<div class="profil-entete">
    <div class="profil-photo">
        <?php if ($artisan['photo']): ?>
            <img src="/MondeDesArtisans/uploads/<?= e($artisan['photo']) ?>"
                 alt="<?= e($artisan['nom']) ?>">
        <?php else: ?>
            <?= $artisan['icone'] ?>
        <?php endif; ?>
    </div>
    <div class="profil-info">
        <h2><?= e($artisan['nom']) ?></h2>
        <p>📂 <?= e($artisan['categorie_nom']) ?></p>
        <p>📍 <?= e($artisan['ville'] ?: 'Ville non renseignée') ?></p>
        <?php if ($artisan['telephone']): ?>
            <p>📞 <?= e($artisan['telephone']) ?></p>
        <?php endif; ?>
        <?php if ($note_moyenne): ?>
            <p>
                <span class="etoiles">
                    <?= str_repeat('★', round($note_moyenne)) ?><?= str_repeat('☆', 5 - round($note_moyenne)) ?>
                </span>
                <?= $note_moyenne ?>/5 — <?= count($avis) ?> avis
            </p>
        <?php endif; ?>
    </div>
</div>

<div class="container">

    <!-- Bio -->
    <?php if ($artisan['bio']): ?>
        <div style="background:#fff;border:1px solid #e0e0d8;border-radius:10px;
                    padding:20px;margin-bottom:28px;">
            <p class="section-titre" style="margin-bottom:10px;">À propos</p>
            <p style="color:#555;line-height:1.7;"><?= e($artisan['bio']) ?></p>
        </div>
    <?php endif; ?>

    <!-- Services -->
    <p class="section-titre">Services proposés</p>
    <?php if (empty($services)): ?>
        <div class="vide" style="margin-bottom:28px;">Aucun service renseigné.</div>
    <?php else: ?>
        <div class="services-liste" style="margin-bottom:32px;">
            <?php foreach ($services as $s): ?>
                <div class="service-carte" style="flex-direction:column;gap:10px;">
                    <?php if ($s['photo']): ?>
                        <img src="/MondeDesArtisans/uploads/<?= e($s['photo']) ?>"
                             alt="<?= e($s['titre']) ?>"
                             style="width:100%;max-height:220px;object-fit:cover;
                                    border-radius:8px;cursor:pointer;"
                             onclick="document.getElementById('lightbox-img').src=this.src;
                                      document.getElementById('lightbox').classList.add('active')">
                    <?php endif; ?>
                    <div style="display:flex;justify-content:space-between;
                                align-items:flex-start;gap:12px;">
                        <div>
                            <div class="service-titre"><?= e($s['titre']) ?></div>
                            <div style="font-size:13px;color:#777;margin-top:4px;">
                                <?= e($s['description']) ?>
                            </div>
                        </div>
                        <div class="service-prix" style="flex-shrink:0;">
                            <?= number_format($s['prix'], 0, ',', ' ') ?> FCFA
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Contacter -->
    <?php if (estConnecte() && !estArtisan()): ?>
        <div style="background:#fff;border:1px solid #e0e0d8;border-radius:10px;
                    padding:20px;margin-bottom:32px;">
            <p class="section-titre" style="margin-bottom:14px;">
                Contacter <?= e($artisan['nom']) ?>
            </p>
            <?php if ($succes_msg): ?>
                <div class="alerte alerte-succes"><?= e($succes_msg) ?></div>
            <?php endif; ?>
            <?php if ($erreur_msg): ?>
                <div class="alerte alerte-erreur"><?= e($erreur_msg) ?></div>
            <?php endif; ?>
            <form method="POST">
                <div class="champ">
                    <label>Votre message</label>
                    <textarea name="contenu"
                              placeholder="Bonjour, je souhaite..."></textarea>
                </div>
                <div style="display:flex;gap:12px;flex-wrap:wrap;">
                    <button type="submit" name="envoyer_message" class="btn-primary">
                        Envoyer le message
                    </button>
                    <a href="/MondeDesArtisans/messages.php?contact=<?= $artisan['user_id'] ?>"
                       class="btn-outline">
                        Voir la conversation
                    </a>
                </div>
            </form>
        </div>
    <?php elseif (!estConnecte()): ?>
        <div class="alerte alerte-succes" style="margin-bottom:32px;">
            <a href="/MondeDesArtisans/connexion.php">Connecte-toi</a>
            pour contacter cet artisan ou laisser un avis.
        </div>
    <?php endif; ?>

    <!-- Avis -->
    <p class="section-titre">Avis clients (<?= count($avis) ?>)</p>

    <?php if (empty($avis)): ?>
        <div class="vide" style="margin-bottom:24px;">Pas encore d'avis.</div>
    <?php else: ?>
        <div class="avis-liste" style="margin-bottom:28px;">
            <?php foreach ($avis as $av): ?>
                <div class="avis-carte">
                    <div class="avis-entete">
                        <strong><?= e($av['client_nom']) ?></strong>
                        <span>
                            <span class="etoiles">
                                <?= str_repeat('★', $av['note']) ?><?= str_repeat('☆', 5 - $av['note']) ?>
                            </span>
                            · <?= date('d/m/Y', strtotime($av['created_at'])) ?>
                        </span>
                    </div>
                    <p style="font-size:14px;color:#555;margin-top:6px;">
                        <?= e($av['commentaire']) ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Formulaire avis -->
    <?php if (estConnecte() && !estArtisan()): ?>
        <div style="background:#fff;border:1px solid #e0e0d8;border-radius:10px;padding:20px;">
            <p class="section-titre" style="margin-bottom:14px;">Laisser un avis</p>
            <?php if ($erreur_avis): ?>
                <div class="alerte alerte-erreur"><?= e($erreur_avis) ?></div>
            <?php endif; ?>
            <form method="POST">
                <div class="champ">
                    <label>Note</label>
                    <select name="note">
                        <option value="">-- Choisis une note --</option>
                        <option value="5">★★★★★ Excellent</option>
                        <option value="4">★★★★☆ Très bien</option>
                        <option value="3">★★★☆☆ Bien</option>
                        <option value="2">★★☆☆☆ Moyen</option>
                        <option value="1">★☆☆☆☆ Mauvais</option>
                    </select>
                </div>
                <div class="champ">
                    <label>Commentaire</label>
                    <textarea name="commentaire"
                              placeholder="Ton expérience avec cet artisan..."></textarea>
                </div>
                <button type="submit" name="ajouter_avis" class="btn-primary">
                    Publier l'avis
                </button>
            </form>
        </div>
    <?php endif; ?>

</div>

<script>
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.getElementById('lightbox').classList.remove('active');
    }
});
</script>

</body>
</html>