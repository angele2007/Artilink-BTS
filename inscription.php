<?php
require_once 'config.php';

if (estConnecte()) {
    header('Location: /MondeDesArtisans/index.php');
    exit;
}

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom   = trim($_POST['nom']   ?? '');
    $email = trim($_POST['email'] ?? '');
    $mdp   = trim($_POST['mdp']   ?? '');
    $mdp2  = trim($_POST['mdp2']  ?? '');
    $role  = $_POST['role']       ?? 'client';

    if (empty($nom) || empty($email) || empty($mdp)) {
        $erreur = "Tous les champs sont obligatoires.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreur = "Email invalide.";
    } elseif (strlen($mdp) < 6) {
        $erreur = "Le mot de passe doit contenir au moins 6 caractères.";
    } elseif ($mdp !== $mdp2) {
        $erreur = "Les mots de passe ne correspondent pas.";
    } elseif (!in_array($role, ['client', 'artisan'])) {
        $erreur = "Rôle invalide.";
    } elseif ($role === 'artisan' && empty($_FILES['diplome']['name'])) {
        $erreur = "Veuillez uploader votre diplôme ou certificat.";
    } else {
        // Vérifie email unique
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $erreur = "Cet email est déjà utilisé.";
        } else {

            // Insère le user
            $stmt = $pdo->prepare("INSERT INTO users (nom, email, mot_de_passe, role) VALUES (?,?,?,?)");
            $stmt->execute([$nom, $email, $mdp, $role]);
            $new_user_id = $pdo->lastInsertId();

            if ($role === 'artisan') {

                // Upload diplôme
                $diplome = '';
                $ext = strtolower(pathinfo($_FILES['diplome']['name'], PATHINFO_EXTENSION));
                $exts_ok = ['jpg','jpeg','png','webp','pdf'];

                if (!in_array($ext, $exts_ok)) {
                    $erreur = "Format diplôme invalide. Formats acceptés : jpg, png, pdf.";
                    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$new_user_id]);
                } elseif ($_FILES['diplome']['size'] > 5 * 1024 * 1024) {
                    $erreur = "Le fichier ne doit pas dépasser 5 Mo.";
                    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$new_user_id]);
                } else {
                    $diplome = 'diplome_' . $new_user_id . '_' . time() . '.' . $ext;
                    move_uploaded_file($_FILES['diplome']['tmp_name'], __DIR__ . '/uploads/' . $diplome);
                }

                if (!$erreur) {
                    // Crée profil artisan avec valide = 0 (en attente)
                    $stmt = $pdo->prepare("
                        INSERT INTO artisans (user_id, categorie_id, diplome, valide)
                        VALUES (?, 1, ?, 0)
                    ");
                    $stmt->execute([$new_user_id, $diplome]);

                    // Pas de connexion auto — doit attendre validation admin
                    header('Location: /MondeDesArtisans/connexion.php?inscription=attente');
                    exit;
                }

            } else {
                // Client connecté directement
                $_SESSION['user_id'] = $new_user_id;
                $_SESSION['nom']     = $nom;
                $_SESSION['role']    = $role;
                header('Location: /MondeDesArtisans/index.php');
                exit;
            }
        }
    }
}

$categories = $pdo->query("SELECT * FROM categories ORDER BY nom")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription — ArtiLink</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
    <style>
        .partie-artisan {
            display: none;
            background: #E1F5EE;
            border: 1px solid #9FE1CB;
            border-radius: 10px;
            padding: 16px;
            margin-top: 8px;
        }
        .upload-zone {
            border: 2px dashed #1D9E75;
            border-radius: 8px;
            padding: 24px;
            text-align: center;
            cursor: pointer;
            transition: background .2s;
            background: #fff;
        }
        .upload-zone:hover { background: #f0fdf8; }
        .upload-zone input { display: none; }
        .upload-icone { font-size: 32px; margin-bottom: 8px; }
        .upload-texte { font-size: 13px; color: #555; }
        .upload-nom   { font-size: 13px; color: #1D9E75; font-weight: bold; margin-top: 8px; }
        .info-attente {
            background: #FFF3CD;
            border: 1px solid #f6d860;
            border-radius: 8px;
            padding: 14px;
            font-size: 13px;
            color: #7D5A00;
            margin-top: 16px;
        }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<?php if (isset($_GET['inscription']) && $_GET['inscription'] === 'attente'): ?>
    <!-- Message après inscription artisan -->
    <div class="container-sm">
        <div class="auth-card" style="text-align:center;">
            <div style="font-size:60px;margin-bottom:16px;">⏳</div>
            <h2 style="margin-bottom:10px;">Inscription reçue !</h2>
            <p style="color:#555;margin-bottom:20px;">
                Votre dossier a été transmis à l'administrateur.<br>
                Vous recevrez une confirmation une fois votre compte <strong>validé</strong>.
            </p>
            <div class="info-attente">
                🔒 Vous pourrez vous connecter uniquement après validation de votre diplôme par l'équipe ArtiLink.
            </div>
            <div style="margin-top:20px;">
                <a href="/MondeDesArtisans/connexion.php" class="btn-outline">← Retour connexion</a>
            </div>
        </div>
    </div>

<?php else: ?>
    <div class="container-sm" style="max-width:520px;">
        <div class="auth-card">
            <h1>Créer un compte</h1>
            <p class="subtitle">Rejoins la communauté ArtiLink</p>

            <?php if ($erreur): ?>
                <div class="alerte alerte-erreur"><?= e($erreur) ?></div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" id="form-inscription">

                <div class="champ">
                    <label>Nom complet *</label>
                    <input type="text" name="nom"
                           placeholder="Ex : Awa Kofi"
                           value="<?= e($_POST['nom'] ?? '') ?>" required>
                </div>

                <div class="champ">
                    <label>Email *</label>
                    <input type="email" name="email"
                           placeholder="ton@email.com"
                           value="<?= e($_POST['email'] ?? '') ?>" required>
                </div>

                <div class="champ">
                    <label>Mot de passe * (min. 6 caractères)</label>
                    <input type="password" name="mdp"
                           placeholder="Minimum 6 caractères" required>
                </div>

                <div class="champ">
                    <label>Confirmer le mot de passe *</label>
                    <input type="password" name="mdp2"
                           placeholder="Répète ton mot de passe" required>
                </div>

                <!-- Choix du rôle -->
                <div class="champ">
                    <label>Tu es :</label>
                    <div class="radio-groupe">
                        <label class="radio-option" onclick="toggleArtisan(false)">
                            <input type="radio" name="role" value="client"
                                   <?= (($_POST['role'] ?? 'client') === 'client') ? 'checked' : '' ?>>
                            <span>👤 Client — je cherche un artisan</span>
                        </label>
                        <label class="radio-option" onclick="toggleArtisan(true)">
                            <input type="radio" name="role" value="artisan"
                                   <?= (($_POST['role'] ?? '') === 'artisan') ? 'checked' : '' ?>>
                            <span>🔧 Artisan — je propose mes services</span>
                        </label>
                    </div>
                </div>

                <!-- Partie visible uniquement si artisan -->
                <div class="partie-artisan" id="partie-artisan">
                    <p style="font-weight:bold;margin-bottom:12px;color:#085041;">
                        📋 Dossier artisan
                    </p>

                    <div class="champ">
                        <label>Catégorie de métier</label>
                        <select name="categorie_id">
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>">
                                    <?= e($cat['icone']) ?> <?= e($cat['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="champ">
                        <label>📎 Diplôme ou certificat professionnel *</label>
                        <div class="upload-zone" onclick="document.getElementById('input-diplome').click()">
                            <input type="file" id="input-diplome" name="diplome"
                                   accept="image/*,.pdf"
                                   onchange="afficherNom(this)">
                            <div class="upload-icone">📄</div>
                            <div class="upload-texte">
                                Clique pour uploader ton diplôme<br>
                                <small>JPG, PNG ou PDF · Max 5 Mo</small>
                            </div>
                            <div class="upload-nom" id="nom-fichier"></div>
                        </div>
                    </div>

                    <div class="info-attente">
                        ⚠️ Votre compte sera <strong>en attente de validation</strong> par l'administrateur avant de pouvoir vous connecter.
                    </div>
                </div>

                <button type="submit" class="btn-primary btn-block" style="margin-top:20px;">
                    Créer mon compte
                </button>

            </form>

            <p class="lien-bas">
                Déjà un compte ? <a href="connexion.php">Se connecter</a>
            </p>
        </div>
    </div>
<?php endif; ?>

<script>
function toggleArtisan(show) {
    document.getElementById('partie-artisan').style.display = show ? 'block' : 'none';
}

function afficherNom(input) {
    const nom = input.files[0] ? input.files[0].name : '';
    document.getElementById('nom-fichier').textContent = nom ? '✅ ' + nom : '';
}

// Affiche la partie artisan si le rôle artisan est déjà sélectionné (après erreur)
window.onload = function() {
    const radio = document.querySelector('input[name="role"]:checked');
    if (radio && radio.value === 'artisan') toggleArtisan(true);
}
</script>

</body>
</html>