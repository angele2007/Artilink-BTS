<?php
require_once 'config.php';

if (estConnecte()) {
    header('Location: /MondeDesArtisans/index.php');
    exit;
}

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $mdp   = trim($_POST['mdp']   ?? '');

    if (empty($email) || empty($mdp)) {
        $erreur = "Remplis tous les champs.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND mot_de_passe = ?");
        $stmt->execute([$email, $mdp]);
        $user = $stmt->fetch();

        if (!$user) {
    $erreur = "Email ou mot de passe incorrect.";
} else {

    // Vérifie si artisan non encore validé
    if ($user['role'] === 'artisan') {
        $stmt = $pdo->prepare("SELECT valide FROM artisans WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $profil = $stmt->fetch();

        if ($profil && $profil['valide'] == 0) {
            $erreur = "⏳ Votre compte est en attente de validation par l'administrateur.";
            // Ne pas continuer
            goto fin_connexion;
        }
    }

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['nom']     = $user['nom'];
    $_SESSION['role']    = $user['role'];

    if ($user['role'] === 'artisan') {
        $stmt = $pdo->prepare("SELECT id FROM artisans WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $artisan = $stmt->fetch();
        if ($artisan) $_SESSION['artisan_id'] = $artisan['id'];
        header('Location: /MondeDesArtisans/dashboard.php');
        exit;
    } elseif ($user['role'] === 'admin') {
        header('Location: /MondeDesArtisans/admin.php');
        exit;
    } else {
        header('Location: /MondeDesArtisans/index.php');
        exit;
    }
}
fin_connexion:

        if (!$user) {
            $erreur = "Email ou mot de passe incorrect.";
        } else {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['nom']     = $user['nom'];
            $_SESSION['role']    = $user['role'];

            if ($user['role'] === 'artisan') {
                $stmt = $pdo->prepare("SELECT id FROM artisans WHERE user_id = ?");
                $stmt->execute([$user['id']]);
                $artisan = $stmt->fetch();
                if ($artisan) {
                    $_SESSION['artisan_id'] = $artisan['id'];
                }
                header('Location: /MondeDesArtisans/dashboard.php');
                exit;
            } else {
                header('Location: /MondeDesArtisans/index.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion — ArtiLink</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            background-image: url('https://i.imgur.com/hw5Nb0P.jpeg');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            display: flex;
            flex-direction: column;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background: linear-gradient(135deg, rgba(20,10,5,0.72) 0%, rgba(80,30,10,0.55) 100%);
            z-index: 0;
        }

        /* Navbar au-dessus de l'overlay */
        .navbar {
            position: relative;
            z-index: 10;
        }

        /* Zone principale */
        .main-wrapper {
            position: relative;
            z-index: 10;
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 40px 60px;
            gap: 40px;
        }

        /* Texte de gauche */
        .left-text {
            flex: 1;
            color: #fff;
            max-width: 320px;
        }
        .left-text h2 {
            font-size: 36px;
            font-weight: 500;
            margin: 0 0 14px;
            line-height: 1.3;
            color: #fff;
        }
        .left-text h2 span { color: #E8A94A; }
        .left-text p {
            font-size: 15px;
            color: rgba(255,255,255,0.70);
            line-height: 1.7;
            margin: 0;
        }

        /* Carte formulaire */
        .auth-card {
            background: rgba(255,255,255,0.97);
            border-radius: 20px;
            padding: 36px 32px;
            width: 360px;
            flex-shrink: 0;
            border: 0.5px solid rgba(255,255,255,0.5);
        }

        .icon-circle {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background: #FBF0DC;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
            font-size: 24px;
        }

        .auth-card h1 {
            font-size: 24px;
            font-weight: 600;
            color: #1a1a18;
            margin: 0 0 4px;
        }

        .subtitle {
            font-size: 13px;
            color: #999;
            margin: 0 0 24px;
        }

        .alerte-erreur {
            background: #fff0f0;
            color: #c0392b;
            border: 1px solid #fcc;
            border-radius: 10px;
            padding: 10px 14px;
            font-size: 13px;
            margin-bottom: 16px;
        }

        .champ { margin-bottom: 16px; }

        .champ label {
            display: block;
            font-size: 13px;
            font-weight: 500;
            color: #444;
            margin-bottom: 6px;
        }

        .champ input {
            width: 100%;
            padding: 11px 14px;
            border: 1px solid #e0ddd8;
            border-radius: 10px;
            font-size: 14px;
            color: #1a1a18;
            background: #faf9f7;
            outline: none;
            transition: border-color 0.2s, background 0.2s;
        }

        .champ input:focus {
            border-color: #C17B1A;
            background: #fff;
        }

        .btn-primary {
            width: 100%;
            padding: 13px;
            background: #C17B1A;
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            margin-top: 6px;
            transition: background 0.2s, transform 0.1s;
        }

        .btn-primary:hover { background: #A96715; }
        .btn-primary:active { transform: scale(0.98); }

        .lien-bas {
            text-align: center;
            font-size: 13px;
            color: #888;
            margin: 18px 0 0;
        }

        .lien-bas a {
            color: #C17B1A;
            font-weight: 500;
            text-decoration: none;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-wrapper {
                flex-direction: column;
                padding: 30px 20px;
                justify-content: center;
            }
            .left-text { max-width: 100%; text-align: center; }
            .auth-card { width: 100%; }
        }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="main-wrapper">

    <div class="left-text">
        <h2>Le marché des<br><span>artisans</span> africains</h2>
        <p>Découvrez des créations uniques, faites à la main par des artisans talentueux à travers tout le continent.</p>
    </div>

    <div class="auth-card">
        <div class="icon-circle">🧑</div>
        <h1>Se connecter</h1>
        <p class="subtitle">Bon retour sur ArtiLink !</p>

        <?php if ($erreur): ?>
            <div class="alerte alerte-erreur"><?= e($erreur) ?></div>
        <?php endif; ?>

        <form method="POST" action="connexion.php">
            <div class="champ">
                <label>Email</label>
                <input type="email" name="email"
                       value="<?= e($_POST['email'] ?? '') ?>"
                       placeholder="ton@email.com" required>
            </div>
            <div class="champ">
                <label>Mot de passe</label>
                <input type="password" name="mdp"
                       placeholder="Ton mot de passe" required>
            </div>
            <button type="submit" class="btn-primary">Se connecter</button>
        </form>

        <p class="lien-bas">
            Pas encore de compte ? <a href="inscription.php">S'inscrire</a>
        </p>
    </div>

</div>

</body>
</html>