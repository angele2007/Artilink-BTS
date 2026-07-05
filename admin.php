<?php
require_once 'config.php';

if (!estConnecte() || $_SESSION['role'] !== 'admin') {
    header('Location: /MondeDesArtisans/connexion.php');
    exit;
}

$succes = '';
$erreur = '';

// Valider artisan
if (isset($_GET['valider'])) {
    $uid = (int)$_GET['valider'];
    $pdo->prepare("UPDATE artisans SET valide = 1, date_validation = NOW() WHERE user_id = ?")
        ->execute([$uid]);
    $succes = "Artisan validé avec succès !";
}

// Refuser artisan
if (isset($_GET['refuser'])) {
    $uid = (int)$_GET['refuser'];
    $stmt = $pdo->prepare("SELECT diplome FROM artisans WHERE user_id = ?");
    $stmt->execute([$uid]);
    $doc = $stmt->fetch();
    if ($doc && $doc['diplome'] && file_exists(__DIR__ . '/uploads/' . $doc['diplome'])) {
        unlink(__DIR__ . '/uploads/' . $doc['diplome']);
    }
    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
    $succes = "Compte refusé et supprimé.";
}

// Supprimer utilisateur
if (isset($_GET['supprimer'])) {
    $id = (int)$_GET['supprimer'];
    $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $cible = $stmt->fetch();
    if (!$cible) {
        $erreur = "Utilisateur introuvable.";
    } elseif ($cible['role'] === 'admin') {
        $erreur = "Impossible de supprimer un administrateur.";
    } else {
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
        $succes = "Utilisateur supprimé.";
    }
}

// Supprimer avis
if (isset($_GET['supprimer_avis'])) {
    $id = (int)$_GET['supprimer_avis'];
    $pdo->prepare("DELETE FROM avis WHERE id = ?")->execute([$id]);
    $succes = "Avis supprimé.";
}

// ============================================================
// FILTRES
// ============================================================

// Filtres artisans
$q_artisan     = trim($_GET['q_artisan']     ?? '');
$f_categorie   = (int)($_GET['f_categorie']  ?? 0);
$f_note_max    = trim($_GET['f_note_max']    ?? '');

// Filtres avis négatifs
$q_avis        = trim($_GET['q_avis']        ?? '');
$f_note_avis   = trim($_GET['f_note_avis']   ?? '');

// Filtres utilisateurs
$q_user        = trim($_GET['q_user']        ?? '');
$f_role        = trim($_GET['f_role']        ?? '');
$f_date_debut  = trim($_GET['f_date_debut']  ?? '');
$f_date_avis_debut = trim($_GET['f_date_avis_debut'] ?? '');
$f_date_avis_fin   = trim($_GET['f_date_avis_fin']   ?? '');
$f_date_fin    = trim($_GET['f_date_fin']    ?? '');

// ============================================================
// REQUÊTES
// ============================================================

// Catégories pour filtre
$categories = $pdo->query("SELECT * FROM categories ORDER BY nom")->fetchAll();

// Artisans avec filtres
$sql_a = "
    SELECT u.id AS user_id, u.nom, u.email, u.created_at,
           a.id AS artisan_id, a.ville, a.valide,
           c.nom AS categorie,
           COUNT(av.id)                                    AS total_avis,
           SUM(CASE WHEN av.note <= 2 THEN 1 ELSE 0 END)  AS mauvais_avis,
           ROUND(AVG(av.note), 1)                          AS note_moyenne
    FROM users u
    JOIN artisans a   ON a.user_id     = u.id
    JOIN categories c ON c.id          = a.categorie_id
    LEFT JOIN avis av ON av.artisan_id = a.id
    WHERE u.role = 'artisan'
";
$p_a = [];
if ($q_artisan !== '') {
    $sql_a .= " AND (u.nom LIKE ? OR u.email LIKE ? OR a.ville LIKE ?)";
    $p_a[] = "%$q_artisan%"; $p_a[] = "%$q_artisan%"; $p_a[] = "%$q_artisan%";
}
if ($f_categorie > 0) {
    $sql_a .= " AND a.categorie_id = ?";
    $p_a[] = $f_categorie;
}
if ($f_date_debut !== '') {
    $sql_a .= " AND u.created_at >= ?";
    $p_a[] = $f_date_debut;
}
if ($f_date_fin !== '') {
    $sql_a .= " AND u.created_at <= ?";
    $p_a[] = $f_date_fin . ' 23:59:59';
}
$sql_a .= " GROUP BY u.id, a.id";
if ($f_note_max !== '') {
    $sql_a .= " HAVING note_moyenne <= ? OR note_moyenne IS NULL";
    $p_a[] = (float)$f_note_max;
}
$sql_a .= " ORDER BY mauvais_avis DESC, note_moyenne ASC";
$stmt = $pdo->prepare($sql_a);
$stmt->execute($p_a);
$artisans = $stmt->fetchAll();

// Avis négatifs avec filtres
$sql_av = "
    SELECT av.*, u_c.nom AS client_nom, u_a.nom AS artisan_nom, a.id AS artisan_id
    FROM avis av
    JOIN users u_c  ON u_c.id  = av.user_id
    JOIN artisans a ON a.id    = av.artisan_id
    JOIN users u_a  ON u_a.id  = a.user_id
    WHERE av.note <= 2
";
$p_av = [];
if ($q_avis !== '') {
    $sql_av .= " AND (u_c.nom LIKE ? OR av.commentaire LIKE ? OR u_a.nom LIKE ?)";
    $p_av[] = "%$q_avis%"; $p_av[] = "%$q_avis%"; $p_av[] = "%$q_avis%";
}
if ($f_note_avis !== '') {
    $sql_av .= " AND av.note = ?";
    $p_av[] = (int)$f_note_avis;
}
if ($f_date_avis_debut !== '') {
    $sql_av .= " AND av.created_at >= ?";
    $p_av[] = $f_date_avis_debut;
}
if ($f_date_avis_fin !== '') {
    $sql_av .= " AND av.created_at <= ?";
    $p_av[] = $f_date_avis_fin . ' 23:59:59';
}
$sql_av .= " ORDER BY av.note ASC, av.created_at DESC";
$stmt = $pdo->prepare($sql_av);
$stmt->execute($p_av);
$mauvais_avis = $stmt->fetchAll();

// Utilisateurs avec filtres
$sql_u = "
    SELECT u.*,
           COUNT(DISTINCT a.id)  AS nb_profils,
           COUNT(DISTINCT av.id) AS nb_avis_recus
    FROM users u
    LEFT JOIN artisans a ON a.user_id    = u.id
    LEFT JOIN avis av    ON av.artisan_id = a.id
    WHERE 1=1
";
$p_u = [];
if ($q_user !== '') {
    $sql_u .= " AND (u.nom LIKE ? OR u.email LIKE ?)";
    $p_u[] = "%$q_user%"; $p_u[] = "%$q_user%";
}
if ($f_role !== '') {
    $sql_u .= " AND u.role = ?";
    $p_u[] = $f_role;
}
if ($f_date_debut !== '') {
    $sql_u .= " AND u.created_at >= ?";
    $p_u[] = $f_date_debut;
}
if ($f_date_fin !== '') {
    $sql_u .= " AND u.created_at <= ?";
    $p_u[] = $f_date_fin . ' 23:59:59';
}
$sql_u .= " GROUP BY u.id ORDER BY u.role, u.created_at DESC";
$stmt = $pdo->prepare($sql_u);
$stmt->execute($p_u);
$tous_users = $stmt->fetchAll();

// Artisans en attente
$en_attente = $pdo->query("
    SELECT a.*, u.nom, u.email, u.created_at AS date_inscription
    FROM artisans a JOIN users u ON u.id = a.user_id
    WHERE a.valide = 0 ORDER BY u.created_at ASC
")->fetchAll();

// Stats globales
$stats = $pdo->query("
    SELECT
        (SELECT COUNT(*) FROM users WHERE role='client')   AS nb_clients,
        (SELECT COUNT(*) FROM users WHERE role='artisan')  AS nb_artisans,
        (SELECT COUNT(*) FROM services)                    AS nb_services,
        (SELECT COUNT(*) FROM avis)                        AS nb_avis,
        (SELECT COUNT(*) FROM messages)                    AS nb_messages,
        (SELECT COUNT(*) FROM avis WHERE note <= 2)        AS nb_mauvais,
        (SELECT COUNT(*) FROM artisans WHERE valide = 0)   AS nb_attente
")->fetch();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administration — ArtiLink</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
    <style>
        .admin-layout { display:flex; min-height:calc(100vh - 57px); }

        /* Sidebar */
        .admin-sidebar { width:220px; background:#1a1a18; color:#fff; flex-shrink:0; padding:20px 0; }
        .admin-sidebar-titre { padding:0 20px 12px; font-size:11px; font-weight:bold; color:#666; letter-spacing:1px; text-transform:uppercase; border-bottom:1px solid #333; margin-bottom:8px; }
        .admin-nav { display:block; padding:11px 20px; color:#ccc; font-size:14px; cursor:pointer; border:none; background:none; width:100%; text-align:left; transition:background .15s; }
        .admin-nav:hover, .admin-nav.actif { background:#1D9E75; color:#fff; text-decoration:none; }

        /* Contenu */
        .admin-content { flex:1; padding:24px; background:#f5f5f0; overflow-y:auto; }
        .admin-section { display:none; }
        .admin-section.active { display:block; }

        /* Stats */
        .stats-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(140px,1fr)); gap:14px; margin-bottom:28px; }
        .stat-box { background:#fff; border:1px solid #e0e0d8; border-radius:10px; padding:16px; text-align:center; }
        .stat-box .nb { font-size:32px; font-weight:bold; color:#1D9E75; }
        .stat-box.danger .nb { color:#e53e3e; }
        .stat-box .lb { font-size:12px; color:#888; margin-top:4px; }

        /* Filtres */
        .filtre-barre { background:#fff; border:1px solid #e0e0d8; border-radius:10px; padding:14px 16px; margin-bottom:16px; display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; }
        .f-champ { flex:1; min-width:130px; }
        .f-champ label { display:block; font-size:12px; font-weight:bold; color:#555; margin-bottom:4px; }
        .f-champ input, .f-champ select { width:100%; padding:7px 10px; font-size:13px; border:1px solid #ccc; border-radius:6px; }

        /* Section head */
        .section-head { display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:10px; }
        .section-head h3 { font-size:17px; font-weight:bold; }

        /* Bouton imprimer */
        .btn-print { background:#1a1a18; color:#fff; padding:7px 14px; border-radius:7px; border:none; font-size:13px; cursor:pointer; }
        .btn-print:hover { background:#333; }

        /* Badges */
        .badge-mauvais { background:#fde8e8; color:#c53030; font-size:12px; padding:2px 8px; border-radius:20px; font-weight:bold; display:inline-block; }
        .badge-ok      { background:#E1F5EE; color:#085041; font-size:12px; padding:2px 8px; border-radius:20px; display:inline-block; }
        .badge-attente { background:#FFF3CD; color:#7D5A00; font-size:12px; padding:2px 8px; border-radius:20px; display:inline-block; }
        .badge-role-artisan { background:#E1F5EE; color:#085041; font-size:11px; padding:2px 8px; border-radius:20px; }
        .badge-role-client  { background:#E6F1FB; color:#0C447C; font-size:11px; padding:2px 8px; border-radius:20px; }
        .badge-role-admin   { background:#1a1a18; color:#fff; font-size:11px; padding:2px 8px; border-radius:20px; }
        .etoile-pleine { color:#f6a623; }
        .etoile-vide   { color:#ddd; }

        /* Boutons actions */
        .btn-suppr { background:#fde8e8; color:#c53030; border:1px solid #f5c6c6; padding:4px 10px; border-radius:6px; font-size:12px; cursor:pointer; text-decoration:none; display:inline-block; }
        .btn-suppr:hover { background:#e53e3e; color:#fff; text-decoration:none; }
        .btn-voir  { background:#E1F5EE; color:#085041; border:1px solid #9FE1CB; padding:4px 10px; border-radius:6px; font-size:12px; text-decoration:none; display:inline-block; }
        .btn-voir:hover { background:#1D9E75; color:#fff; text-decoration:none; }
        .btn-valider { background:#1D9E75; color:#fff; padding:7px 16px; border-radius:8px; font-size:13px; text-decoration:none; font-weight:bold; display:inline-block; }
        .btn-valider:hover { background:#178a63; text-decoration:none; }

        .vide-sm { text-align:center; padding:30px; color:#aaa; font-size:14px; }
        .alerte-admin { padding:12px 16px; border-radius:8px; margin-bottom:16px; font-size:14px; }

        /* Impression */
        @media print {
            .admin-sidebar, .navbar, .filtre-barre,
            .btn-print, .btn-suppr, .btn-voir, .btn-valider,
            .admin-section:not(.active) { display:none !important; }
            .admin-content { padding:0; background:white; }
            .admin-section.active { display:block !important; }
            body { background:white; }
            .print-entete { display:block !important; }
            table { border-collapse:collapse; width:100%; }
            th, td { border:1px solid #ccc; padding:8px; font-size:12px; }
            .no-print { display:none !important; }
        }
        .print-entete { display:none; text-align:center; margin-bottom:20px; padding-bottom:12px; border-bottom:2px solid #1D9E75; }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="admin-layout">

    <!-- SIDEBAR -->
    <div class="admin-sidebar">
        <div class="admin-sidebar-titre">Administration</div>
        <button class="admin-nav actif" onclick="afficher('dashboard',this)">📊 Tableau de bord</button>
        <button class="admin-nav" onclick="afficher('artisans',this)">
            🔧 Artisans (<?= count($artisans) ?>)
        </button>
        <button class="admin-nav" onclick="afficher('avis_negatifs',this)">
            ⭐ Avis négatifs
            <?php if ($stats['nb_mauvais'] > 0): ?>
                <span style="background:#e53e3e;color:#fff;font-size:11px;padding:1px 6px;border-radius:20px;"><?= $stats['nb_mauvais'] ?></span>
            <?php endif; ?>
        </button>
        <button class="admin-nav" onclick="afficher('utilisateurs',this)">
            👥 Utilisateurs (<?= count($tous_users) ?>)
        </button>
        <button class="admin-nav" onclick="afficher('validation',this)">
            ✅ Validation artisans
            <?php if ($stats['nb_attente'] > 0): ?>
                <span style="background:#e53e3e;color:#fff;font-size:11px;padding:1px 6px;border-radius:20px;"><?= $stats['nb_attente'] ?></span>
            <?php endif; ?>
        </button>
        <div style="border-top:1px solid #333;margin:16px 0;"></div>
        <a href="/MondeDesArtisans/index.php" class="admin-nav">← Retour au site</a>
    </div>

    <!-- CONTENU -->
    <div class="admin-content">

        <?php if ($succes): ?>
            <div class="alerte-admin alerte-succes"><?= e($succes) ?></div>
        <?php endif; ?>
        <?php if ($erreur): ?>
            <div class="alerte-admin alerte-erreur"><?= e($erreur) ?></div>
        <?php endif; ?>

        <!-- ===== TABLEAU DE BORD ===== -->
        <div id="dashboard" class="admin-section active">

            <div class="print-entete">
                <h2 style="color:#1D9E75;">ArtiLink — Tableau de bord admin</h2>
                <p>Imprimé le <?= date('d/m/Y à H:i') ?></p>
            </div>

            <div class="section-head">
                <h3>📊 Tableau de bord</h3>
                <button class="btn-print" onclick="window.print()">🖨️ Imprimer</button>
            </div>

            <div class="stats-grid">
                <div class="stat-box"><div class="nb"><?= $stats['nb_artisans'] ?></div><div class="lb">Artisans</div></div>
                <div class="stat-box"><div class="nb"><?= $stats['nb_clients'] ?></div><div class="lb">Clients</div></div>
                <div class="stat-box"><div class="nb"><?= $stats['nb_services'] ?></div><div class="lb">Services publiés</div></div>
                <div class="stat-box"><div class="nb"><?= $stats['nb_avis'] ?></div><div class="lb">Avis total</div></div>
                <div class="stat-box"><div class="nb"><?= $stats['nb_messages'] ?></div><div class="lb">Messages</div></div>
                <div class="stat-box danger"><div class="nb"><?= $stats['nb_mauvais'] ?></div><div class="lb">Avis négatifs</div></div>
                <div class="stat-box danger"><div class="nb"><?= $stats['nb_attente'] ?></div><div class="lb">En attente validation</div></div>
            </div>

            <!-- Artisans à surveiller -->
            <div class="section-head">
                <h3>⚠️ Artisans à surveiller</h3>
            </div>
            <?php $a_surveiller = array_filter($artisans, fn($a) => $a['mauvais_avis'] > 0); ?>
            <?php if (empty($a_surveiller)): ?>
                <div class="vide-sm">Aucun artisan avec des avis négatifs 🎉</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Artisan</th><th>Catégorie</th><th>Ville</th><th>Note</th><th>Mauvais avis</th><th class="no-print">Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($a_surveiller as $a): ?>
                            <tr>
                                <td><strong><?= e($a['nom']) ?></strong><br><small style="color:#999;"><?= e($a['email']) ?></small></td>
                                <td><?= e($a['categorie']) ?></td>
                                <td><?= e($a['ville'] ?: '—') ?></td>
                                <td style="color:<?= $a['note_moyenne'] < 3 ? '#e53e3e' : '#1D9E75' ?>;font-weight:bold;"><?= $a['note_moyenne'] ?>/5</td>
                                <td><span class="badge-mauvais"><?= $a['mauvais_avis'] ?>/<?= $a['total_avis'] ?></span></td>
                                <td class="no-print" style="display:flex;gap:6px;">
                                    <a href="/MondeDesArtisans/profil.php?id=<?= $a['artisan_id'] ?>" class="btn-voir" target="_blank">Profil</a>
                                    <a href="admin.php?supprimer=<?= $a['user_id'] ?>" class="btn-suppr" onclick="return confirm('Supprimer ?')">Supprimer</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- ===== ARTISANS ===== -->
        <div id="artisans" class="admin-section">

            <div class="print-entete">
                <h2 style="color:#1D9E75;">Liste des artisans</h2>
                <p><?= count($artisans) ?> artisan(s) · Imprimé le <?= date('d/m/Y') ?></p>
            </div>

            <div class="section-head">
                <h3>🔧 Artisans (<?= count($artisans) ?>)</h3>
                <button class="btn-print" onclick="window.print()">🖨️ Imprimer</button>
            </div>

            <!-- Filtres artisans -->
            <form method="GET">
                <input type="hidden" name="tab" value="artisans">
                <div class="filtre-barre">
                    <div class="f-champ">
                        <label>🔍 Rechercher</label>
                        <input type="text" name="q_artisan" 
                            placeholder="Nom, email, ville..." 
                            value="<?= e($q_artisan) ?>">
                    </div>
                    <div class="f-champ">
                        <label>Catégorie</label>
                        <select name="f_categorie">
                            <option value="">Toutes</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>" 
                                        <?= $f_categorie == $cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="f-champ">
                        <label>Note max</label>
                        <select name="f_note_max">
                            <option value="">Toutes</option>
                            <option value="2" <?= $f_note_max==='2' ? 'selected':'' ?>>≤ 2★ (problématiques)</option>
                            <option value="3" <?= $f_note_max==='3' ? 'selected':'' ?>>≤ 3★</option>
                            <option value="4" <?= $f_note_max==='4' ? 'selected':'' ?>>≤ 4★</option>
                        </select>
                    </div>
                    <div class="f-champ">
                        <label>📅 Inscrit du</label>
                        <input type="date" name="f_date_debut" 
                            value="<?= e($f_date_debut) ?>">
                    </div>
                    <div class="f-champ">
                        <label>📅 Au</label>
                        <input type="date" name="f_date_fin" 
                            value="<?= e($f_date_fin) ?>">
                    </div>
                    <div style="display:flex;gap:6px;align-items:flex-end;">
                        <button type="submit" class="btn-primary" 
                                style="padding:7px 14px;font-size:13px;">
                            Filtrer
                        </button>
                        <a href="admin.php?tab=artisans" class="btn-outline" 
                        style="padding:7px 14px;font-size:13px;">
                            Reset
                        </a>
                    </div>
                </div>
            </form>

            <?php if (empty($artisans)): ?>
                <div class="vide-sm">Aucun artisan trouvé.</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Artisan</th><th>Catégorie</th><th>Ville</th><th>Note</th><th>Avis</th><th>Mauvais</th><th>Statut</th><th>Inscrit</th><th class="no-print">Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($artisans as $a): ?>
                            <tr>
                                <td><strong><?= e($a['nom']) ?></strong><br><small style="color:#999;"><?= e($a['email']) ?></small></td>
                                <td><?= e($a['categorie']) ?></td>
                                <td><?= e($a['ville'] ?: '—') ?></td>
                                <td style="color:<?= $a['note_moyenne'] && $a['note_moyenne'] < 3 ? '#e53e3e' : '#1D9E75' ?>;font-weight:bold;">
                                    <?= $a['note_moyenne'] ?? '—' ?>/5
                                </td>
                                <td style="text-align:center;"><?= $a['total_avis'] ?></td>
                                <td style="text-align:center;">
                                    <?php if ($a['mauvais_avis'] > 0): ?>
                                        <span class="badge-mauvais"><?= $a['mauvais_avis'] ?></span>
                                    <?php else: ?>
                                        <span class="badge-ok">0</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($a['valide']): ?>
                                        <span class="badge-ok">✅ Validé</span>
                                    <?php else: ?>
                                        <span class="badge-attente">⏳ Attente</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:12px;color:#777;"><?= date('d/m/Y', strtotime($a['created_at'])) ?></td>
                                <td class="no-print" style="display:flex;gap:6px;flex-wrap:wrap;">
                                    <a href="/MondeDesArtisans/profil.php?id=<?= $a['artisan_id'] ?>" class="btn-voir" target="_blank">Profil</a>
                                    <a href="admin.php?supprimer=<?= $a['user_id'] ?>" class="btn-suppr" onclick="return confirm('Supprimer ?')">Supprimer</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="8" style="text-align:right;font-weight:bold;font-size:13px;">
                                Total : <?= count($artisans) ?> artisan(s)
                            </td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
        </div>

        <!-- ===== AVIS NÉGATIFS ===== -->
        <div id="avis_negatifs" class="admin-section">

            <div class="print-entete">
                <h2 style="color:#1D9E75;">Avis négatifs (≤ 2★)</h2>
                <p><?= count($mauvais_avis) ?> avis · Imprimé le <?= date('d/m/Y') ?></p>
            </div>

            <div class="section-head">
                <h3>⭐ Avis négatifs <span class="badge-mauvais"><?= count($mauvais_avis) ?></span></h3>
                <button class="btn-print" onclick="window.print()">🖨️ Imprimer</button>
            </div>

            <!-- Filtres avis négatifs -->
            <form method="GET">
                <input type="hidden" name="tab" value="avis_negatifs">
                <div class="filtre-barre">
                    <div class="f-champ">
                        <label>🔍 Rechercher</label>
                        <input type="text" name="q_avis" 
                            placeholder="Client, artisan, commentaire..." 
                            value="<?= e($q_avis) ?>">
                    </div>
                    <div class="f-champ">
                        <label>Note exacte</label>
                        <select name="f_note_avis">
                            <option value="">Toutes (≤ 2★)</option>
                            <option value="1" <?= $f_note_avis==='1' ? 'selected':'' ?>>★☆☆☆☆ (1)</option>
                            <option value="2" <?= $f_note_avis==='2' ? 'selected':'' ?>>★★☆☆☆ (2)</option>
                        </select>
                    </div>
                    <div class="f-champ">
                        <label>📅 Du</label>
                        <input type="date" name="f_date_avis_debut" 
                            value="<?= e($_GET['f_date_avis_debut'] ?? '') ?>">
                    </div>
                    <div class="f-champ">
                        <label>📅 Au</label>
                        <input type="date" name="f_date_avis_fin" 
                            value="<?= e($_GET['f_date_avis_fin'] ?? '') ?>">
                    </div>
                    <div style="display:flex;gap:6px;align-items:flex-end;">
                        <button type="submit" class="btn-primary" 
                                style="padding:7px 14px;font-size:13px;">
                            Filtrer
                        </button>
                        <a href="admin.php?tab=avis_negatifs" class="btn-outline" 
                        style="padding:7px 14px;font-size:13px;">
                            Reset
                        </a>
                    </div>
                </div>
            </form>

            <?php if (empty($mauvais_avis)): ?>
                <div class="vide-sm">Aucun avis négatif 🎉</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Client</th><th>Artisan</th><th>Note</th><th>Commentaire</th><th>Date</th><th class="no-print">Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($mauvais_avis as $av): ?>
                            <tr style="background:<?= $av['note'] == 1 ? '#fff8f8' : '#fff' ?>">
                                <td><?= e($av['client_nom']) ?></td>
                                <td>
                                    <a href="/MondeDesArtisans/profil.php?id=<?= $av['artisan_id'] ?>" target="_blank" style="color:#1D9E75;">
                                        <?= e($av['artisan_nom']) ?>
                                    </a>
                                </td>
                                <td>
                                    <?php for ($i=1;$i<=5;$i++): ?>
                                        <span class="<?= $i<=$av['note'] ? 'etoile-pleine' : 'etoile-vide' ?>">★</span>
                                    <?php endfor; ?>
                                </td>
                                <td style="font-size:13px;max-width:280px;"><?= e($av['commentaire']) ?></td>
                                <td style="font-size:12px;color:#777;white-space:nowrap;"><?= date('d/m/Y',strtotime($av['created_at'])) ?></td>
                                <td class="no-print">
                                    <a href="admin.php?supprimer_avis=<?= $av['id'] ?>" class="btn-suppr" onclick="return confirm('Supprimer ?')">Supprimer</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5" style="text-align:right;font-weight:bold;font-size:13px;">Total : <?= count($mauvais_avis) ?> avis négatif(s)</td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
        </div>

        <!-- ===== UTILISATEURS ===== -->
        <div id="utilisateurs" class="admin-section">

            <div class="print-entete">
                <h2 style="color:#1D9E75;">Liste des utilisateurs</h2>
                <p><?= count($tous_users) ?> utilisateur(s) · Imprimé le <?= date('d/m/Y') ?></p>
            </div>

            <div class="section-head">
                <h3>👥 Utilisateurs (<?= count($tous_users) ?>)</h3>
                <button class="btn-print" onclick="window.print()">🖨️ Imprimer</button>
            </div>

            <!-- Filtres utilisateurs -->
            <form method="GET">
                <input type="hidden" name="tab" value="utilisateurs">
                <div class="filtre-barre">
                    <div class="f-champ">
                        <label>🔍 Rechercher</label>
                        <input type="text" name="q_user" placeholder="Nom ou email..." value="<?= e($q_user) ?>">
                    </div>
                    <div class="f-champ">
                        <label>Rôle</label>
                        <select name="f_role">
                            <option value="">Tous</option>
                            <option value="client"  <?= $f_role==='client'  ? 'selected':'' ?>>👤 Client</option>
                            <option value="artisan" <?= $f_role==='artisan' ? 'selected':'' ?>>🔧 Artisan</option>
                            <option value="admin"   <?= $f_role==='admin'   ? 'selected':'' ?>>👑 Admin</option>
                        </select>
                    </div>
                    <div class="f-champ">
                        <label>Inscrit du</label>
                        <input type="date" name="f_date_debut" value="<?= e($f_date_debut) ?>">
                    </div>
                    <div class="f-champ">
                        <label>Au</label>
                        <input type="date" name="f_date_fin" value="<?= e($f_date_fin) ?>">
                    </div>
                    <div>
                        <button type="submit" class="btn-primary" style="padding:7px 14px;font-size:13px;">Filtrer</button>
                        <a href="admin.php?tab=utilisateurs" class="btn-outline" style="padding:7px 14px;font-size:13px;margin-left:6px;">Reset</a>
                    </div>
                </div>
            </form>

            <?php if (empty($tous_users)): ?>
                <div class="vide-sm">Aucun utilisateur trouvé.</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>#</th><th>Nom</th><th>Email</th><th>Rôle</th><th>Inscrit le</th><th class="no-print">Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($tous_users as $u): ?>
                            <tr>
                                <td style="color:#aaa;font-size:12px;">#<?= $u['id'] ?></td>
                                <td><strong><?= e($u['nom']) ?></strong></td>
                                <td style="font-size:13px;color:#555;"><?= e($u['email']) ?></td>
                                <td>
                                    <span class="badge-role-<?= $u['role'] ?>">
                                        <?= $u['role']==='artisan' ? '🔧 Artisan' : ($u['role']==='admin' ? '👑 Admin' : '👤 Client') ?>
                                    </span>
                                </td>
                                <td style="font-size:12px;color:#777;"><?= date('d/m/Y',strtotime($u['created_at'])) ?></td>
                                <td class="no-print">
                                    <?php if ($u['role'] !== 'admin'): ?>
                                        <a href="admin.php?supprimer=<?= $u['id'] ?>" class="btn-suppr" onclick="return confirm('Supprimer ?')">Supprimer</a>
                                    <?php else: ?>
                                        <span style="color:#aaa;font-size:12px;">Protégé</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5" style="text-align:right;font-weight:bold;font-size:13px;">Total : <?= count($tous_users) ?> utilisateur(s)</td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
        </div>

        <!-- ===== VALIDATION ARTISANS ===== -->
        <div id="validation" class="admin-section">

            <div class="print-entete">
                <h2 style="color:#1D9E75;">Artisans en attente de validation</h2>
                <p><?= count($en_attente) ?> en attente · Imprimé le <?= date('d/m/Y') ?></p>
            </div>

            <div class="section-head">
                <h3>✅ Validation artisans
                    <?php if (count($en_attente) > 0): ?>
                        <span class="badge-mauvais"><?= count($en_attente) ?> en attente</span>
                    <?php endif; ?>
                </h3>
                <button class="btn-print" onclick="window.print()">🖨️ Imprimer</button>
            </div>

            <?php if (empty($en_attente)): ?>
                <div class="vide-sm">Aucun artisan en attente 🎉</div>
            <?php else: ?>
                <div style="display:flex;flex-direction:column;gap:16px;">
                    <?php foreach ($en_attente as $a): ?>
                        <div style="background:#fff;border:1px solid #e0e0d8;border-radius:10px;padding:20px;display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap;">
                            <!-- Diplôme -->
                            <div style="flex-shrink:0;">
                                <?php if ($a['diplome']): ?>
                                    <?php $ext = pathinfo($a['diplome'], PATHINFO_EXTENSION); ?>
                                    <?php if ($ext === 'pdf'): ?>
                                        <a href="/MondeDesArtisans/uploads/<?= e($a['diplome']) ?>" target="_blank"
                                           style="width:90px;height:90px;background:#fde8e8;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:36px;text-decoration:none;">
                                            📄
                                        </a>
                                    <?php else: ?>
                                        <a href="/MondeDesArtisans/uploads/<?= e($a['diplome']) ?>" target="_blank">
                                            <img src="/MondeDesArtisans/uploads/<?= e($a['diplome']) ?>"
                                                 style="width:90px;height:90px;object-fit:cover;border-radius:8px;border:1px solid #e0e0d8;">
                                        </a>
                                    <?php endif; ?>
                                    <div style="font-size:11px;color:#888;text-align:center;margin-top:4px;">Diplôme</div>
                                <?php else: ?>
                                    <div style="width:90px;height:90px;background:#f5f5f0;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#aaa;font-size:12px;text-align:center;">
                                        Pas de document
                                    </div>
                                <?php endif; ?>
                            </div>
                            <!-- Infos -->
                            <div style="flex:1;">
                                <div style="font-size:16px;font-weight:bold;margin-bottom:4px;"><?= e($a['nom']) ?></div>
                                <div style="font-size:13px;color:#777;margin-bottom:4px;">📧 <?= e($a['email']) ?></div>
                                <div style="font-size:13px;color:#777;margin-bottom:12px;">
                                    📅 Inscrit le <?= date('d/m/Y à H:i', strtotime($a['date_inscription'])) ?>
                                </div>
                                <div style="display:flex;gap:10px;flex-wrap:wrap;" class="no-print">
                                    <a href="admin.php?valider=<?= $a['user_id'] ?>" class="btn-valider"
                                       onclick="return confirm('Valider <?= e($a['nom']) ?> ?')">
                                       ✅ Valider le compte
                                    </a>
                                    <a href="admin.php?refuser=<?= $a['user_id'] ?>" class="btn-suppr"
                                       style="padding:8px 16px;font-size:13px;"
                                       onclick="return confirm('Refuser <?= e($a['nom']) ?> ?')">
                                       ❌ Refuser
                                    </a>
                                    <?php if ($a['diplome']): ?>
                                        <a href="/MondeDesArtisans/uploads/<?= e($a['diplome']) ?>" target="_blank" class="btn-voir" style="padding:8px 14px;">
                                            📎 Voir diplôme
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<script>
function afficher(id, btn) {
    document.querySelectorAll('.admin-section').forEach(s => s.classList.remove('active'));
    document.querySelectorAll('.admin-nav').forEach(b => b.classList.remove('actif'));
    document.getElementById(id).classList.add('active');
    btn.classList.add('actif');
}

// Restaure l'onglet après filtre
window.onload = function() {
    const tab = new URLSearchParams(window.location.search).get('tab');
    if (tab) {
        const btn = document.querySelector(`[onclick="afficher('${tab}',this)"]`);
        if (btn) afficher(tab, btn);
    }
}
</script>

</body>
</html>