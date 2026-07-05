<?php
require_once 'config.php';
requiertConnexion();

$user_id = $_SESSION['user_id'];
$erreur  = '';

// Envoi d'un message
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $destinataire_id = (int)($_POST['destinataire_id'] ?? 0);
    $contenu         = trim($_POST['contenu'] ?? '');
    $photo           = '';

    // Gestion photo jointe
    if (!empty($_FILES['photo']['name'])) {
        $extension     = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
        $extensions_ok = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

        if (!in_array($extension, $extensions_ok)) {
            $erreur = "Format invalide. Utilise jpg, png ou gif.";
        } elseif ($_FILES['photo']['size'] > 5 * 1024 * 1024) {
            $erreur = "La photo ne doit pas dépasser 5 Mo.";
        } else {
            $photo = 'msg_' . $user_id . '_' . time() . '.' . $extension;
            move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/uploads/' . $photo);
        }
    }

    if (!$erreur && $destinataire_id > 0 && ($contenu !== '' || $photo !== '')) {
        $stmt = $pdo->prepare("
            INSERT INTO messages (expediteur_id, destinataire_id, contenu, photo)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $destinataire_id, $contenu, $photo]);
        header('Location: /MondeDesArtisans/messages.php?contact=' . $destinataire_id);
        exit;
    }
}

// Liste des conversations
$stmt = $pdo->prepare("
    SELECT DISTINCT
        u.id, u.nom, u.role,
        (
            SELECT COUNT(*) FROM messages
            WHERE destinataire_id = ? AND expediteur_id = u.id AND lu = 0
        ) AS non_lus
    FROM messages m
    JOIN users u ON u.id = CASE
        WHEN m.expediteur_id   = ? THEN m.destinataire_id
        WHEN m.destinataire_id = ? THEN m.expediteur_id
    END
    WHERE m.expediteur_id = ? OR m.destinataire_id = ?
    ORDER BY non_lus DESC
");
$stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id]);
$conversations = $stmt->fetchAll();

// Conversation ouverte
$contact_id   = (int)($_GET['contact'] ?? 0);
$contact      = null;
$fil_messages = [];

if ($contact_id > 0) {
    $stmt = $pdo->prepare("SELECT id, nom, role FROM users WHERE id = ?");
    $stmt->execute([$contact_id]);
    $contact = $stmt->fetch();

    if ($contact) {
        $stmt = $pdo->prepare("
            UPDATE messages SET lu = 1
            WHERE expediteur_id = ? AND destinataire_id = ?
        ");
        $stmt->execute([$contact_id, $user_id]);

        $stmt = $pdo->prepare("
            SELECT m.*, u.nom AS expediteur_nom
            FROM messages m
            JOIN users u ON u.id = m.expediteur_id
            WHERE (m.expediteur_id = ? AND m.destinataire_id = ?)
               OR (m.expediteur_id = ? AND m.destinataire_id = ?)
            ORDER BY m.envoye_le ASC
        ");
        $stmt->execute([$user_id, $contact_id, $contact_id, $user_id]);
        $fil_messages = $stmt->fetchAll();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages — ArtiLink</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
    <style>
        .msg-layout {
            display: grid;
            grid-template-columns: 280px 1fr;
            height: calc(100vh - 57px);
            overflow: hidden;
        }
        .msg-sidebar {
            border-right: 1px solid #e0e0d8;
            background: #fff;
            overflow-y: auto;
        }
        .msg-sidebar-titre {
            padding: 16px;
            font-weight: bold;
            font-size: 14px;
            border-bottom: 1px solid #e0e0d8;
            color: #555;
            background: #f5f5f0;
        }
        .contact-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 16px;
            border-bottom: 1px solid #f5f5f0;
            text-decoration: none;
            color: inherit;
            transition: background .15s;
        }
        .contact-item:hover { background: #f5f5f0; text-decoration: none; }
        .contact-item.actif { background: #E1F5EE; }
        .contact-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #E1F5EE;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 16px;
            color: #085041;
            flex-shrink: 0;
        }
        .contact-info { flex: 1; }
        .contact-nom { font-size: 14px; font-weight: bold; }
        .contact-role { font-size: 12px; color: #999; }
        .badge-nonlu {
            background: #1D9E75;
            color: #fff;
            font-size: 11px;
            padding: 2px 7px;
            border-radius: 20px;
        }
        .msg-zone {
            display: flex;
            flex-direction: column;
            background: #f5f5f0;
            overflow: hidden;
        }
        .msg-entete {
            background: #fff;
            border-bottom: 1px solid #e0e0d8;
            padding: 14px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .msg-fil {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .bulle-wrap { display: flex; flex-direction: column; }
        .bulle-wrap.moi  { align-items: flex-end; }
        .bulle-wrap.autre { align-items: flex-start; }
        .bulle {
            max-width: 65%;
            padding: 10px 14px;
            border-radius: 12px;
            font-size: 14px;
            line-height: 1.5;
        }
        .bulle-moi   { background: #1D9E75; color: #fff; border-bottom-right-radius: 4px; }
        .bulle-autre { background: #fff; border: 1px solid #e0e0d8; border-bottom-left-radius: 4px; }
        .bulle-photo {
            max-width: 260px;
            border-radius: 12px;
            overflow: hidden;
            cursor: pointer;
        }
        .bulle-photo img {
            width: 100%;
            display: block;
            border-radius: 12px;
            transition: opacity .2s;
        }
        .bulle-photo img:hover { opacity: 0.9; }
        .bulle-heure {
            font-size: 11px;
            color: #aaa;
            margin-top: 4px;
            padding: 0 4px;
        }
        .msg-saisie {
            background: #fff;
            border-top: 1px solid #e0e0d8;
            padding: 12px 20px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .msg-saisie-ligne {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .msg-saisie input[type="text"] {
            flex: 1;
            padding: 10px 14px;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-size: 14px;
        }
        .msg-saisie input[type="text"]:focus {
            outline: none;
            border-color: #1D9E75;
        }
        .btn-photo {
            padding: 9px 14px;
            border: 1px solid #ccc;
            border-radius: 8px;
            background: #f5f5f0;
            cursor: pointer;
            font-size: 18px;
            color: #555;
            flex-shrink: 0;
        }
        .btn-photo:hover { background: #E1F5EE; border-color: #1D9E75; }
        .preview-photo {
            display: none;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
            background: #E1F5EE;
            border-radius: 8px;
            font-size: 13px;
            color: #085041;
        }
        .preview-photo img {
            height: 48px;
            width: 48px;
            object-fit: cover;
            border-radius: 6px;
        }
        .preview-photo .suppr {
            cursor: pointer;
            color: #e53e3e;
            font-size: 18px;
            margin-left: auto;
        }
        .msg-vide {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #aaa;
            flex-direction: column;
            gap: 12px;
        }

        /* Lightbox pour agrandir les photos */
        .lightbox {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.85);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        .lightbox.active { display: flex; }
        .lightbox img {
            max-width: 90vw;
            max-height: 90vh;
            border-radius: 8px;
        }
        .lightbox-close {
            position: absolute;
            top: 20px;
            right: 28px;
            color: #fff;
            font-size: 36px;
            cursor: pointer;
            line-height: 1;
        }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<!-- Lightbox -->
<div class="lightbox" id="lightbox" onclick="fermerLightbox()">
    <span class="lightbox-close">✕</span>
    <img id="lightbox-img" src="" alt="Photo">
</div>

<div class="msg-layout">

    <!-- Sidebar conversations -->
    <div class="msg-sidebar">
        <div class="msg-sidebar-titre">💬 Mes conversations</div>

        <?php if (empty($conversations)): ?>
            <div style="padding:20px;font-size:13px;color:#aaa;text-align:center;line-height:1.6;">
                Aucune conversation.<br>
                <?php if (!estArtisan()): ?>
                    Visite le profil d'un artisan pour lui écrire.
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php foreach ($conversations as $c): ?>
                <a href="/MondeDesArtisans/messages.php?contact=<?= $c['id'] ?>"
                   class="contact-item <?= $contact_id === (int)$c['id'] ? 'actif' : '' ?>">
                    <div class="contact-avatar">
                        <?= strtoupper(mb_substr($c['nom'], 0, 1)) ?>
                    </div>
                    <div class="contact-info">
                        <div class="contact-nom"><?= e($c['nom']) ?></div>
                        <div class="contact-role">
                            <?= $c['role'] === 'artisan' ? '🔧 Artisan' : '👤 Client' ?>
                        </div>
                    </div>
                    <?php if ($c['non_lus'] > 0): ?>
                        <span class="badge-nonlu"><?= $c['non_lus'] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Zone messages -->
    <div class="msg-zone">

        <?php if (!$contact): ?>
            <div class="msg-vide">
                <span style="font-size:48px;">💬</span>
                <span>Sélectionne une conversation</span>
            </div>

        <?php else: ?>

            <div class="msg-entete">
                <div class="contact-avatar" style="width:36px;height:36px;font-size:14px;">
                    <?= strtoupper(mb_substr($contact['nom'], 0, 1)) ?>
                </div>
                <div>
                    <div style="font-weight:bold;"><?= e($contact['nom']) ?></div>
                    <div style="font-size:12px;color:#999;">
                        <?= $contact['role'] === 'artisan' ? '🔧 Artisan' : '👤 Client' ?>
                    </div>
                </div>
            </div>

            <div class="msg-fil" id="fil">
                <?php if (empty($fil_messages)): ?>
                    <div style="text-align:center;color:#aaa;font-size:13px;">
                        Début de la conversation
                    </div>
                <?php else: ?>
                    <?php foreach ($fil_messages as $m): ?>
                        <?php $c_est_moi = ((int)$m['expediteur_id'] === $user_id); ?>
                        <div class="bulle-wrap <?= $c_est_moi ? 'moi' : 'autre' ?>">

                            <!-- Photo jointe -->
                            <?php if ($m['photo']): ?>
                                <div class="bulle-photo">
                                    <img src="/MondeDesArtisans/uploads/<?= e($m['photo']) ?>"
                                         alt="Photo"
                                         onclick="ouvrirLightbox(this.src); event.stopPropagation();">
                                </div>
                            <?php endif; ?>

                            <!-- Texte -->
                            <?php if ($m['contenu']): ?>
                                <div class="bulle <?= $c_est_moi ? 'bulle-moi' : 'bulle-autre' ?>">
                                    <?= e($m['contenu']) ?>
                                </div>
                            <?php endif; ?>

                            <div class="bulle-heure">
                                <?= $c_est_moi ? 'Vous' : e($m['expediteur_nom']) ?>
                                · <?= date('d/m H:i', strtotime($m['envoye_le'])) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if ($erreur): ?>
                <div style="padding:8px 20px;background:#fde8e8;color:#c53030;font-size:13px;">
                    <?= e($erreur) ?>
                </div>
            <?php endif; ?>

            <!-- Zone de saisie -->
            <form method="POST" enctype="multipart/form-data" class="msg-saisie" id="form-msg">
                <input type="hidden" name="destinataire_id" value="<?= $contact['id'] ?>">

                <!-- Prévisualisation photo -->
                <div class="preview-photo" id="preview">
                    <img id="preview-img" src="" alt="preview">
                    <span id="preview-nom"></span>
                    <span class="suppr" onclick="supprimerPhoto()" title="Retirer">✕</span>
                </div>

                <div class="msg-saisie-ligne">
                    <!-- Bouton photo caché -->
                    <input type="file" name="photo" id="input-photo"
                           accept="image/*" style="display:none"
                           onchange="previsualiser(this)">

                    <button type="button" class="btn-photo"
                            onclick="document.getElementById('input-photo').click()"
                            title="Joindre une photo">
                        📷
                    </button>

                    <input type="text" name="contenu"
                           id="input-msg"
                           placeholder="Écrire un message..."
                           autocomplete="off">

                    <button type="submit" class="btn-primary">Envoyer ↗</button>
                </div>
            </form>

        <?php endif; ?>
    </div>
</div>

<script>
// Scroll automatique vers le bas
const fil = document.getElementById('fil');
if (fil) fil.scrollTop = fil.scrollHeight;

// Prévisualisation photo avant envoi
function previsualiser(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => {
            document.getElementById('preview-img').src = e.target.result;
            document.getElementById('preview-nom').textContent = input.files[0].name;
            document.getElementById('preview').style.display = 'flex';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

// Retirer la photo sélectionnée
function supprimerPhoto() {
    document.getElementById('input-photo').value = '';
    document.getElementById('preview').style.display = 'none';
    document.getElementById('preview-img').src = '';
}

// Lightbox
function ouvrirLightbox(src) {
    document.getElementById('lightbox-img').src = src;
    document.getElementById('lightbox').classList.add('active');
}

function fermerLightbox() {
    document.getElementById('lightbox').classList.remove('active');
}

// Fermer lightbox avec Échap
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') fermerLightbox();
});
</script>

</body>
</html>