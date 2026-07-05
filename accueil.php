<?php
require_once 'config.php';

if (estConnecte()) {
    header('Location: /MondeDesArtisans/index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ArtiLink — Plateforme des artisans</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
    <style>
        * { box-sizing: border-box; }

        body { background: #0f0c08; color: #fff; }

        /* ===== HERO ===== */
        .landing-hero {
            min-height: 100vh;
            background-image: url('https://i.imgur.com/hw5Nb0P.jpeg');
            background-size: cover;
            background-position: center top;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 60px 24px;
            position: relative;
            overflow: hidden;
        }
        .landing-hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background: rgba(15, 8, 3, 0.68);
            z-index: 0;
        }
        .landing-hero > * { position: relative; z-index: 1; }

        .landing-logo {
            font-size: 28px;
            font-weight: bold;
            margin-bottom: 48px;
            letter-spacing: -0.5px;
            color: #fff;
        }
        .landing-logo span { color: #E8A94A; }

        .landing-hero h1 {
            font-size: 48px;
            font-weight: bold;
            line-height: 1.2;
            margin-bottom: 20px;
            max-width: 700px;
        }
        .landing-hero h1 span { color: #E8A94A; }

        .landing-hero p {
            font-size: 18px;
            color: rgba(255,255,255,0.65);
            margin-bottom: 40px;
            max-width: 500px;
            line-height: 1.6;
        }
        .landing-btns {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            justify-content: center;
        }
        .btn-landing-primary {
            background: #C17B1A;
            color: #fff;
            padding: 14px 32px;
            border-radius: 10px;
            font-size: 16px;
            font-weight: bold;
            text-decoration: none;
            transition: background .2s;
        }
        .btn-landing-primary:hover { background: #A96715; text-decoration: none; }

        .btn-landing-outline {
            background: transparent;
            color: #fff;
            padding: 13px 32px;
            border-radius: 10px;
            font-size: 16px;
            border: 1px solid rgba(255,255,255,0.35);
            text-decoration: none;
            transition: border-color .2s, color .2s;
        }
        .btn-landing-outline:hover {
            border-color: #E8A94A;
            color: #E8A94A;
            text-decoration: none;
        }

        .scroll-hint {
            position: absolute;
            bottom: 32px;
            left: 50%;
            transform: translateX(-50%);
            color: rgba(255,255,255,0.35);
            font-size: 13px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            animation: bounce 2s infinite;
            z-index: 1;
        }
        @keyframes bounce {
            0%, 100% { transform: translateX(-50%) translateY(0); }
            50%       { transform: translateX(-50%) translateY(8px); }
        }

        /* ===== STATS ===== */
        .stats-bande {
            background: #150f08;
            border-top: 1px solid rgba(232,169,74,0.2);
            border-bottom: 1px solid rgba(232,169,74,0.2);
            padding: 40px 24px;
            display: flex;
            justify-content: center;
            gap: 60px;
            flex-wrap: wrap;
            text-align: center;
        }
        .stat-chiffre {
            font-size: 36px;
            font-weight: bold;
            color: #E8A94A;
        }
        .stat-label {
            font-size: 14px;
            color: #777;
            margin-top: 4px;
        }

        /* ===== SECTIONS ===== */
        .section {
            padding: 72px 24px;
            max-width: 1000px;
            margin: 0 auto;
        }
        .section-label {
            font-size: 12px;
            font-weight: bold;
            color: #E8A94A;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 12px;
        }
        .section h2 {
            font-size: 32px;
            font-weight: bold;
            margin-bottom: 12px;
            color: #fff;
        }
        .section-sep {
            width: 40px;
            height: 3px;
            background: #C17B1A;
            border-radius: 2px;
            margin: 12px 0 24px;
        }
        .section > p {
            color: #888;
            font-size: 16px;
            margin-bottom: 40px;
            max-width: 500px;
            line-height: 1.6;
        }

        /* ===== CATÉGORIES ===== */
        .cats-grille {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
            gap: 14px;
        }
        .cat-card {
            background: #1a1208;
            border: 1px solid rgba(232,169,74,0.15);
            border-radius: 12px;
            padding: 20px 14px;
            text-align: center;
            cursor: pointer;
            transition: border-color .2s, transform .2s;
            text-decoration: none;
            color: inherit;
            display: block;
        }
        .cat-card:hover {
            border-color: #E8A94A;
            transform: translateY(-3px);
            text-decoration: none;
            color: #fff;
        }
        .cat-emoji { font-size: 28px; margin-bottom: 8px; }
        .cat-nom   { font-size: 13px; color: #aaa; }

        /* ===== ÉTAPES ===== */
        .etapes {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 24px;
        }
        .etape {
            background: #1a1208;
            border: 1px solid rgba(232,169,74,0.15);
            border-radius: 14px;
            padding: 28px 20px;
            text-align: center;
        }
        .etape-num {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #C17B1A;
            color: #fff;
            font-size: 16px;
            font-weight: bold;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
        }
        .etape h3 { font-size: 16px; font-weight: bold; margin-bottom: 8px; color: #fff; }
        .etape p  { font-size: 13px; color: #888; line-height: 1.6; margin: 0; }

        /* ===== CTA ===== */
        .cta-artisan {
            background: #1a1208;
            border: 1px solid rgba(232,169,74,0.35);
            border-radius: 16px;
            padding: 48px 32px;
            text-align: center;
            max-width: 800px;
            margin: 0 auto 72px;
        }
        .cta-artisan h2 { font-size: 28px; margin-bottom: 12px; color: #fff; }
        .cta-artisan p  { color: #888; margin-bottom: 28px; font-size: 15px; }
        .cta-btns { display: flex; gap: 14px; justify-content: center; flex-wrap: wrap; }

        /* ===== FOOTER ===== */
        footer {
            border-top: 1px solid rgba(232,169,74,0.15);
            padding: 24px;
            text-align: center;
            color: #555;
            font-size: 13px;
        }
        footer span { color: #E8A94A; }
    </style>
</head>
<body>

<!-- ===== HERO ===== -->
<div class="landing-hero">
    <div class="landing-logo">Arti<span>Link</span></div>
    <h1>La vitrine des <span>artisans locaux</span></h1>
    <p>Trouve le coiffeur, couturier, menuisier ou électricien qu'il te faut — en quelques secondes.</p>
    <div class="landing-btns">
        <a href="/MondeDesArtisans/inscription.php" class="btn-landing-primary">Créer mon compte</a>
        <a href="/MondeDesArtisans/connexion.php" class="btn-landing-outline">Se connecter</a>
    </div>
    <div class="scroll-hint">
        <span>Découvrir</span>
        <span>↓</span>
    </div>
</div>

<!-- ===== STATS ===== -->
<div class="stats-bande">
    <div class="stat-item">
        <div class="stat-chiffre">500+</div>
        <div class="stat-label">Artisans inscrits</div>
    </div>
    <div class="stat-item">
        <div class="stat-chiffre">10</div>
        <div class="stat-label">Catégories de métiers</div>
    </div>
    <div class="stat-item">
        <div class="stat-chiffre">1 200+</div>
        <div class="stat-label">Clients satisfaits</div>
    </div>
    <div class="stat-item">
        <div class="stat-chiffre">100%</div>
        <div class="stat-label">Gratuit pour les artisans</div>
    </div>
</div>

<!-- ===== CATÉGORIES ===== -->
<div class="section">
    <div class="section-label">Nos métiers</div>
    <h2>Tous les artisans dont vous avez besoin</h2>
    <div class="section-sep"></div>
    <p>De la coiffure à la menuiserie, trouvez l'expert qu'il vous faut près de chez vous.</p>
    <div class="cats-grille">
        <?php
        $cats = [
            ['✂️', 'Coiffure'],
            ['🧵', 'Couture'],
            ['🔨', 'Menuiserie'],
            ['🔌', 'Électricité'],
            ['🔧', 'Plomberie'],
            ['🎨', 'Peinture'],
            ['📱', 'Réparation'],
            ['🔥', 'Soudure'],
            ['🌿', 'Jardinage'],
            ['🛠️', 'Autre'],
        ];
        foreach ($cats as $c):
        ?>
            <a href="/MondeDesArtisans/inscription.php" class="cat-card">
                <div class="cat-emoji"><?= $c[0] ?></div>
                <div class="cat-nom"><?= $c[1] ?></div>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- ===== COMMENT CA MARCHE ===== -->
<div class="section">
    <div class="section-label">Simple et rapide</div>
    <h2>Comment ça marche ?</h2>
    <div class="section-sep"></div>
    <p>En 3 étapes, tu es visible par des centaines de clients.</p>
    <div class="etapes">
        <div class="etape">
            <div class="etape-num">1</div>
            <h3>Créez votre compte</h3>
            <p>Inscrivez-vous et renseignez votre métier et localisation</p>
        </div>
        <div class="etape">
            <div class="etape-num">2</div>
            <h3>Publiez vos services</h3>
            <p>Ajoutez photos, tarifs et descriptions de vos prestations</p>
        </div>
        <div class="etape">
            <div class="etape-num">3</div>
            <h3>Recevez des clients</h3>
            <p>Les clients vous contactent directement via l'application</p>
        </div>
    </div>
</div>

<!-- ===== CTA ARTISAN ===== -->
<div class="cta-artisan">
    <h2>Vous êtes artisan ?</h2>
    <p>Rejoignez des centaines d'artisans qui ont déjà créé leur vitrine en ligne. C'est gratuit !</p>
    <div class="cta-btns">
        <a href="/MondeDesArtisans/inscription.php" class="btn-landing-primary">Créer mon profil artisan</a>
        <a href="/MondeDesArtisans/connexion.php" class="btn-landing-outline">J'ai déjà un compte</a>
    </div>
</div>

<!-- ===== FOOTER ===== -->
<footer>
    © 2026 <span>ArtiLink</span> — Tous droits réservés · Projet BTS
</footer>

</body>
</html>