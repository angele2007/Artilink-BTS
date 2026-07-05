<?php
require_once 'config.php';
requiertArtisan();

// Récupère artisan_id
if (isset($_SESSION['artisan_id'])) {
    $artisan_id = $_SESSION['artisan_id'];
} else {
    $stmt = $pdo->prepare("SELECT id FROM artisans WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $artisan = $stmt->fetch();
    if (!$artisan) {
        header('Location: /MondeDesArtisans/modifier_profil.php');
        exit;
    }
    $artisan_id = $artisan['id'];
    $_SESSION['artisan_id'] = $artisan_id;
}

// Profil artisan
$stmt = $pdo->prepare("
    SELECT a.*, u.nom, u.email, c.nom AS categorie_nom
    FROM artisans a
    JOIN users u      ON u.id = a.user_id
    JOIN categories c ON c.id = a.categorie_id
    WHERE a.id = ?
");
$stmt->execute([$artisan_id]);
$artisan = $stmt->fetch();

// ---- Services ----
$q_service = trim($_GET['q_service'] ?? '');
$sql_services = "SELECT * FROM services WHERE artisan_id = ?";
$p_services   = [$artisan_id];
if ($q_service !== '') {
    $sql_services .= " AND (titre LIKE ? OR description LIKE ?)";
    $p_services[] = "%$q_service%";
    $p_services[] = "%$q_service%";
}
$sql_services .= " ORDER BY id DESC";
$stmt = $pdo->prepare($sql_services);
$stmt->execute($p_services);
$services = $stmt->fetchAll();

// ---- Avis ----
$q_avis      = trim($_GET['q_avis']      ?? '');
$filtre_note = trim($_GET['filtre_note'] ?? '');
$sql_avis = "
    SELECT av.*, u.nom AS client_nom
    FROM avis av JOIN users u ON u.id = av.user_id
    WHERE av.artisan_id = ?
";
$p_avis = [$artisan_id];
if ($q_avis !== '') {
    $sql_avis .= " AND (u.nom LIKE ? OR av.commentaire LIKE ?)";
    $p_avis[] = "%$q_avis%";
    $p_avis[] = "%$q_avis%";
}
if ($filtre_note !== '') {
    $sql_avis .= " AND av.note = ?";
    $p_avis[] = (int)$filtre_note;
}
$sql_avis .= " ORDER BY av.created_at DESC";
$stmt = $pdo->prepare($sql_avis);
$stmt->execute($p_avis);
$avis = $stmt->fetchAll();

// ---- Messages ----
$q_msg = trim($_GET['q_msg'] ?? '');
$filtre_lu = $_GET['filtre_lu'] ?? '';
$sql_msg = "
    SELECT m.*, u.nom AS expediteur_nom
    FROM messages m JOIN users u ON u.id = m.expediteur_id
    WHERE m.destinataire_id = ?
";
$p_msg = [$_SESSION['user_id']];
if ($q_msg !== '') {
    $sql_msg .= " AND (u.nom LIKE ? OR m.contenu LIKE ?)";
    $p_msg[] = "%$q_msg%";
    $p_msg[] = "%$q_msg%";
}
if ($filtre_lu !== '') {
    $sql_msg .= " AND m.lu = ?";
    $p_msg[] = (int)$filtre_lu;
}
$sql_msg .= " ORDER BY m.envoye_le DESC";
$stmt = $pdo->prepare($sql_msg);
$stmt->execute($p_msg);
$messages = $stmt->fetchAll();

// ---- Carnet ----
$q_carnet      = trim($_GET['q_carnet']      ?? '');
$filtre_statut = trim($_GET['filtre_statut'] ?? '');
$date_debut    = trim($_GET['date_debut']    ?? '');
$date_fin      = trim($_GET['date_fin']      ?? '');
$sql_carnet = "SELECT * FROM carnet WHERE artisan_id = ?";
$p_carnet   = [$artisan_id];
if ($q_carnet !== '') {
    $sql_carnet .= " AND (client_nom LIKE ? OR service LIKE ?)";
    $p_carnet[] = "%$q_carnet%";
    $p_carnet[] = "%$q_carnet%";
}
if ($filtre_statut !== '') {
    $sql_carnet .= " AND statut = ?";
    $p_carnet[] = $filtre_statut;
}
if ($date_debut !== '') {
    $sql_carnet .= " AND date_service >= ?";
    $p_carnet[] = $date_debut;
}
if ($date_fin !== '') {
    $sql_carnet .= " AND date_service <= ?";
    $p_carnet[] = $date_fin;
}
$sql_carnet .= " ORDER BY date_service DESC";
$stmt = $pdo->prepare($sql_carnet);
$stmt->execute($p_carnet);
$carnet = $stmt->fetchAll();
$total_carnet      = array_sum(array_column($carnet, 'montant'));
$total_paye_carnet = array_sum(array_map(fn($e) => $e['statut']==='payé' ? $e['montant'] : 0, $carnet));

// Statistiques globales
$nb_msg_nonlus = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE destinataire_id = ? AND lu = 0");
$nb_msg_nonlus->execute([$_SESSION['user_id']]);
$non_lus = $nb_msg_nonlus->fetchColumn();

$note_moy = $avis ? round(array_sum(array_column($avis,'note')) / count($avis), 1) : null;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — ArtiLink</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
    <style>
        /* ======= LAYOUT ======= */
        .dash-layout {
            display: flex;
            min-height: calc(100vh - 57px);
        }
        .dash-sidebar {
            width: 230px;
            background: #1a1a18;
            flex-shrink: 0;
            padding: 20px 0;
        }
        .dash-sidebar-titre {
            padding: 0 20px 12px;
            font-size: 11px;
            font-weight: bold;
            color: #666;
            letter-spacing: 1px;
            text-transform: uppercase;
            border-bottom: 1px solid #333;
            margin-bottom: 8px;
        }
        .dash-nav {
            display: block;
            padding: 11px 20px;
            color: #ccc;
            font-size: 14px;
            cursor: pointer;
            border: none;
            background: none;
            width: 100%;
            text-align: left;
            transition: background .15s;
        }
        .dash-nav:hover, .dash-nav.actif {
            background: #1D9E75;
            color: #fff;
        }
        .dash-content {
            flex: 1;
            padding: 24px;
            background: #f5f5f0;
            overflow-y: auto;
        }
        .dash-section { display: none; }
        .dash-section.active { display: block; }

        /* ======= STATS ======= */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px,1fr));
            gap: 14px;
            margin-bottom: 28px;
        }
        .stat-box {
            background: #fff;
            border: 1px solid #e0e0d8;
            border-radius: 10px;
            padding: 18px;
            text-align: center;
        }
        .stat-box .nb  { font-size: 34px; font-weight: bold; color: #1D9E75; }
        .stat-box .lb  { font-size: 12px; color: #888; margin-top: 4px; }

        /* ======= FILTRES ======= */
        .filtre-barre {
            background: #fff;
            border: 1px solid #e0e0d8;
            border-radius: 10px;
            padding: 14px 16px;
            margin-bottom: 16px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: flex-end;
        }
        .filtre-barre .f-champ { flex: 1; min-width: 140px; }
        .filtre-barre label {
            display: block;
            font-size: 12px;
            font-weight: bold;
            color: #555;
            margin-bottom: 4px;
        }
        .filtre-barre input,
        .filtre-barre select {
            width: 100%;
            padding: 7px 10px;
            font-size: 13px;
            border: 1px solid #ccc;
            border-radius: 6px;
        }

        /* ======= ENTÊTE SECTION ======= */
        .section-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .section-head h3 {
            font-size: 17px;
            font-weight: bold;
            color: #1a1a18;
        }

        /* ======= BADGES ======= */
        .badge-nonlu  { background: #1D9E75; color:#fff; font-size:11px; padding:2px 7px; border-radius:20px; }
        .badge-paye   { background:#E1F5EE; color:#085041; font-size:11px; padding:2px 8px; border-radius:20px; font-weight:bold; }
        .badge-attente{ background:#FFF3CD; color:#7D5A00; font-size:11px; padding:2px 8px; border-radius:20px; font-weight:bold; }
        .badge-annule { background:#fde8e8; color:#c53030; font-size:11px; padding:2px 8px; border-radius:20px; font-weight:bold; }
        .etoiles { color:#f6a623; }

        /* ======= BOUTON IMPRIMER ======= */
        .btn-print {
            background: #1a1a18;
            color: #fff;
            padding: 7px 14px;
            border-radius: 7px;
            border: none;
            font-size: 13px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-print:hover { background: #333; }

        /* ======= IMPRESSION ======= */
        @media print {
            .dash-sidebar, .navbar, .filtre-barre,
            .section-head .btn-print, .section-head form,
            .dash-section:not(.active), button, .btn-primary,
            .btn-outline, .btn-danger { display: none !important; }
            .dash-content { padding: 0; background: white; }
            .dash-section.active { display: block !important; }
            body { background: white; }
            .print-entete { display: block !important; }
            table { border-collapse: collapse; width: 100%; }
            th, td { border: 1px solid #ccc; padding: 8px; font-size: 12px; }
        }
        .print-entete {
            display: none;
            text-align: center;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid #1D9E75;
        }

        /* ======= VIDE ======= */
        .vide-sm { text-align:center; padding:30px; color:#aaa; font-size:14px; }

        /* ======= SERVICE MINI CARTE ======= */
        .service-mini {
            background: #fff;
            border: 1px solid #e0e0d8;
            border-radius: 8px;
            padding: 12px 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .service-mini-info { flex: 1; }
        .service-mini-titre { font-weight: bold; font-size: 14px; }
        .service-mini-desc  { font-size: 12px; color: #777; margin-top: 2px; }
        .service-mini-prix  { font-weight: bold; color: #1D9E75; white-space: nowrap; }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="dash-layout">

    <!-- ===== SIDEBAR ===== -->
    <div class="dash-sidebar">
        <div style="padding:0 20px 16px;border-bottom:1px solid #333;margin-bottom:8px;">
            <div style="font-size:14px;font-weight:bold;color:#fff;">
                👋 <?= e($artisan['nom']) ?>
            </div>
            <div style="font-size:12px;color:#888;margin-top:2px;">
                <?= e($artisan['categorie_nom']) ?>
            </div>
        </div>

        <button class="dash-nav actif" onclick="afficher('accueil',this)">📊 Vue d'ensemble</button>
        <button class="dash-nav" onclick="afficher('services',this)">🔧 Mes services</button>
        <button class="dash-nav" onclick="afficher('avis',this)">⭐ Mes avis</button>
        <button class="dash-nav" onclick="afficher('messages',this)">
            💬 Messages
            <?php if ($non_lus > 0): ?>
                <span class="badge-nonlu"><?= $non_lus ?></span>
            <?php endif; ?>
        </button>
        <button class="dash-nav" onclick="afficher('carnet',this)">📒 Carnet clients</button>

        <div style="border-top:1px solid #333;margin:16px 0;"></div>
        <a href="/MondeDesArtisans/modifier_profil.php" class="dash-nav">✏️ Modifier profil</a>
        <a href="/MondeDesArtisans/profil.php?id=<?= $artisan_id ?>" class="dash-nav" target="_blank">👁️ Ma vitrine</a>
    </div>

    <!-- ===== CONTENU ===== -->
    <div class="dash-content">

        <!-- ============ VUE D'ENSEMBLE ============ -->
        <div id="accueil" class="dash-section active">

            <!-- En-tête impression -->
            <div class="print-entete">
                <h2 style="color:#1D9E75;">ArtiLink — Dashboard</h2>
                <p><?= e($artisan['nom']) ?> · <?= e($artisan['categorie_nom']) ?> · Imprimé le <?= date('d/m/Y') ?></p>
            </div>

            <div class="section-head">
                <h3>📊 Vue d'ensemble</h3>
                <button class="btn-print" onclick="window.print()">🖨️ Imprimer le résumé</button>
            </div>

            <div class="stats-grid">
                <div class="stat-box">
                    <div class="nb"><?= count($services) ?></div>
                    <div class="lb">Services</div>
                </div>
                <div class="stat-box">
                    <div class="nb"><?= count($avis) ?></div>
                    <div class="lb">Avis reçus</div>
                </div>
                <div class="stat-box">
                    <div class="nb"><?= $note_moy ?? '—' ?></div>
                    <div class="lb">Note moyenne</div>
                </div>
                <div class="stat-box">
                    <div class="nb" style="<?= $non_lus > 0 ? 'color:#e53e3e' : '' ?>">
                        <?= $non_lus ?>
                    </div>
                    <div class="lb">Messages non lus</div>
                </div>
                <div class="stat-box">
                    <div class="nb"><?= count($carnet) ?></div>
                    <div class="lb">Clients servis</div>
                </div>
                <div class="stat-box">
                    <div class="nb" style="font-size:18px;">
                        <?= number_format($total_paye_carnet, 0, ',', ' ') ?>
                    </div>
                    <div class="lb">FCFA encaissés</div>
                </div>
            </div>

            <!-- Résumé services -->
            <div style="margin-bottom:24px;">
                <div class="section-head">
                    <h3>🔧 Mes services</h3>
                    <a href="/MondeDesArtisans/mes_services.php" class="btn-outline" style="font-size:13px;">Gérer</a>
                </div>
                <?php if (empty($services)): ?>
                    <div class="vide-sm">Aucun service. <a href="/MondeDesArtisans/mes_services.php">Ajouter</a></div>
                <?php else: ?>
                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <?php foreach (array_slice($services, 0, 3) as $s): ?>
                            <div class="service-mini">
                                <div class="service-mini-info">
                                    <div class="service-mini-titre"><?= e($s['titre']) ?></div>
                                    <div class="service-mini-desc"><?= e($s['description']) ?></div>
                                </div>
                                <div class="service-mini-prix"><?= number_format($s['prix'],0,',',' ') ?> FCFA</div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (count($services) > 3): ?>
                            <div style="text-align:center;font-size:13px;color:#888;">
                                + <?= count($services) - 3 ?> autres services
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Résumé avis -->
            <div>
                <div class="section-head">
                    <h3>⭐ Derniers avis</h3>
                </div>
                <?php if (empty($avis)): ?>
                    <div class="vide-sm">Pas encore d'avis.</div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr><th>Client</th><th>Note</th><th>Commentaire</th><th>Date</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($avis, 0, 5) as $av): ?>
                                <tr>
                                    <td><?= e($av['client_nom']) ?></td>
                                    <td><span class="etoiles"><?= str_repeat('★',$av['note']) ?></span><?= str_repeat('☆',5-$av['note']) ?></td>
                                    <td><?= e($av['commentaire']) ?></td>
                                    <td style="font-size:12px;color:#888;"><?= date('d/m/Y',strtotime($av['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- ============ SERVICES ============ -->
        <div id="services" class="dash-section">

            <div class="print-entete">
                <h2 style="color:#1D9E75;">Mes services — <?= e($artisan['nom']) ?></h2>
                <p>Imprimé le <?= date('d/m/Y') ?></p>
            </div>

            <div class="section-head">
                <h3>🔧 Mes services (<?= count($services) ?>)</h3>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <a href="/MondeDesArtisans/mes_services.php" class="btn-primary" style="font-size:13px;">+ Ajouter</a>
                    <button class="btn-print" onclick="window.print()">🖨️ Imprimer</button>
                </div>
            </div>

            <!-- Filtre services -->
            <form method="GET" id="form-services">
                <input type="hidden" name="tab" value="services">
                <div class="filtre-barre">
                    <div class="f-champ">
                        <label>🔍 Rechercher</label>
                        <input type="text" name="q_service"
                               placeholder="Titre ou description..."
                               value="<?= e($q_service) ?>">
                    </div>
                    <div>
                        <button type="submit" class="btn-primary" style="padding:7px 14px;font-size:13px;">Filtrer</button>
                        <a href="?tab=services" class="btn-outline" style="padding:7px 14px;font-size:13px;margin-left:6px;">Reset</a>
                    </div>
                </div>
            </form>

            <?php if (empty($services)): ?>
                <div class="vide-sm">Aucun service trouvé.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Titre</th>
                            <th>Description</th>
                            <th>Prix (FCFA)</th>
                            <th class="no-print">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($services as $i => $s): ?>
                            <tr>
                                <td style="color:#aaa;font-size:12px;"><?= $i+1 ?></td>
                                <td><strong><?= e($s['titre']) ?></strong></td>
                                <td style="font-size:13px;color:#777;"><?= e($s['description']) ?></td>
                                <td style="font-weight:bold;color:#1D9E75;">
                                    <?= number_format($s['prix'],0,',',' ') ?>
                                </td>
                                <td class="no-print">
                                    <div style="display:flex;gap:6px;">
                                        <a href="/MondeDesArtisans/mes_services.php?modifier=<?= $s['id'] ?>"
                                           class="btn-outline" style="font-size:11px;padding:4px 8px;">✏️</a>
                                        <a href="/MondeDesArtisans/mes_services.php?supprimer=<?= $s['id'] ?>"
                                           class="btn-danger" style="font-size:11px;padding:4px 8px;"
                                           onclick="return confirm('Supprimer ?')">🗑️</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" style="text-align:right;font-weight:bold;font-size:13px;">
                                Total <?= count($services) ?> service(s)
                            </td>
                            <td style="font-weight:bold;color:#1D9E75;">
                                <?= number_format(array_sum(array_column($services,'prix')),0,',',' ') ?> FCFA
                            </td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
        </div>

        <!-- ============ AVIS ============ -->
        <div id="avis" class="dash-section">

            <div class="print-entete">
                <h2 style="color:#1D9E75;">Mes avis — <?= e($artisan['nom']) ?></h2>
                <p>Note moyenne : <?= $note_moy ?? '—' ?>/5 · Imprimé le <?= date('d/m/Y') ?></p>
            </div>

            <div class="section-head">
                <h3>⭐ Mes avis (<?= count($avis) ?>)</h3>
                <button class="btn-print" onclick="window.print()">🖨️ Imprimer</button>
            </div>

            <!-- Filtres avis -->
            <form method="GET">
                <input type="hidden" name="tab" value="avis">
                <div class="filtre-barre">
                    <div class="f-champ">
                        <label>🔍 Rechercher</label>
                        <input type="text" name="q_avis"
                               placeholder="Nom du client ou commentaire..."
                               value="<?= e($q_avis) ?>">
                    </div>
                    <div class="f-champ">
                        <label>⭐ Note</label>
                        <select name="filtre_note">
                            <option value="">Toutes</option>
                            <?php for ($n = 5; $n >= 1; $n--): ?>
                                <option value="<?= $n ?>" <?= $filtre_note == $n ? 'selected' : '' ?>>
                                    <?= str_repeat('★',$n) ?><?= str_repeat('☆',5-$n) ?> (<?= $n ?>)
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn-primary" style="padding:7px 14px;font-size:13px;">Filtrer</button>
                        <a href="?tab=avis" class="btn-outline" style="padding:7px 14px;font-size:13px;margin-left:6px;">Reset</a>
                    </div>
                </div>
            </form>

            <?php if (empty($avis)): ?>
                <div class="vide-sm">Aucun avis trouvé.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr><th>Client</th><th>Note</th><th>Commentaire</th><th>Date</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($avis as $av): ?>
                            <tr>
                                <td><strong><?= e($av['client_nom']) ?></strong></td>
                                <td>
                                    <span class="etoiles"><?= str_repeat('★',$av['note']) ?></span><?= str_repeat('☆',5-$av['note']) ?>
                                    <span style="font-size:12px;color:#888;">(<?= $av['note'] ?>/5)</span>
                                </td>
                                <td><?= e($av['commentaire']) ?></td>
                                <td style="font-size:12px;color:#888;white-space:nowrap;">
                                    <?= date('d/m/Y',strtotime($av['created_at'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2" style="text-align:right;font-weight:bold;font-size:13px;">
                                Moyenne :
                            </td>
                            <td colspan="2" style="font-weight:bold;color:#1D9E75;">
                                <?= $note_moy ?>/5 sur <?= count($avis) ?> avis
                            </td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
        </div>

        <!-- ============ MESSAGES ============ -->
        <div id="messages" class="dash-section">

            <div class="print-entete">
                <h2 style="color:#1D9E75;">Mes messages — <?= e($artisan['nom']) ?></h2>
                <p>Imprimé le <?= date('d/m/Y') ?></p>
            </div>

            <div class="section-head">
                <h3>💬 Messages reçus (<?= count($messages) ?>)</h3>
                <div style="display:flex;gap:8px;">
                    <a href="/MondeDesArtisans/messages.php" class="btn-primary" style="font-size:13px;">
                        Ouvrir la messagerie
                    </a>
                    <button class="btn-print" onclick="window.print()">🖨️ Imprimer</button>
                </div>
            </div>

            <!-- Filtres messages -->
            <form method="GET">
                <input type="hidden" name="tab" value="messages">
                <div class="filtre-barre">
                    <div class="f-champ">
                        <label>🔍 Rechercher</label>
                        <input type="text" name="q_msg"
                               placeholder="Nom de l'expéditeur ou contenu..."
                               value="<?= e($q_msg) ?>">
                    </div>
                    <div class="f-champ">
                        <label>Statut</label>
                        <select name="filtre_lu">
                            <option value="">Tous</option>
                            <option value="0" <?= $filtre_lu === '0' ? 'selected' : '' ?>>Non lus</option>
                            <option value="1" <?= $filtre_lu === '1' ? 'selected' : '' ?>>Lus</option>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn-primary" style="padding:7px 14px;font-size:13px;">Filtrer</button>
                        <a href="?tab=messages" class="btn-outline" style="padding:7px 14px;font-size:13px;margin-left:6px;">Reset</a>
                    </div>
                </div>
            </form>

            <?php if (empty($messages)): ?>
                <div class="vide-sm">Aucun message trouvé.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>De</th>
                            <th>Message</th>
                            <th>Date</th>
                            <th>Statut</th>
                            <th class="no-print">Répondre</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($messages as $m): ?>
                            <tr style="<?= $m['lu'] == 0 ? 'background:#f0fdf8;' : '' ?>">
                                <td><strong><?= e($m['expediteur_nom']) ?></strong></td>
                                <td style="font-size:13px;max-width:300px;">
                                    <?= e(mb_substr($m['contenu'], 0, 80)) ?><?= strlen($m['contenu']) > 80 ? '…' : '' ?>
                                </td>
                                <td style="font-size:12px;color:#888;white-space:nowrap;">
                                    <?= date('d/m H:i', strtotime($m['envoye_le'])) ?>
                                </td>
                                <td>
                                    <?php if ($m['lu'] == 0): ?>
                                        <span class="badge-nonlu">Non lu</span>
                                    <?php else: ?>
                                        <span style="font-size:12px;color:#aaa;">Lu</span>
                                    <?php endif; ?>
                                </td>
                                <td class="no-print">
                                    <a href="/MondeDesArtisans/messages.php?contact=<?= $m['expediteur_id'] ?>"
                                       class="btn-voir" style="font-size:12px;padding:4px 8px;">
                                       Répondre →
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- ============ CARNET ============ -->
        <div id="carnet" class="dash-section">

            <div class="print-entete">
                <h2 style="color:#1D9E75;">Carnet clients — <?= e($artisan['nom']) ?></h2>
                <p>
                    Total : <?= number_format($total_carnet,0,',',' ') ?> FCFA ·
                    Payé : <?= number_format($total_paye_carnet,0,',',' ') ?> FCFA ·
                    Imprimé le <?= date('d/m/Y') ?>
                </p>
            </div>

            <div class="section-head">
                <h3>📒 Carnet clients (<?= count($carnet) ?> entrées)</h3>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <a href="/MondeDesArtisans/carnet.php" class="btn-primary" style="font-size:13px;">+ Ajouter</a>
                    <button class="btn-print" onclick="window.print()">🖨️ Imprimer liste</button>
                </div>
            </div>

            <!-- Filtres carnet -->
            <form method="GET">
                <input type="hidden" name="tab" value="carnet">
                <div class="filtre-barre">
                    <div class="f-champ">
                        <label>🔍 Rechercher</label>
                        <input type="text" name="q_carnet"
                               placeholder="Nom client ou service..."
                               value="<?= e($q_carnet) ?>">
                    </div>
                    <div class="f-champ">
                        <label>Statut</label>
                        <select name="filtre_statut">
                            <option value="">Tous</option>
                            <option value="payé"       <?= $filtre_statut==='payé'       ? 'selected':'' ?>>✅ Payé</option>
                            <option value="en attente" <?= $filtre_statut==='en attente' ? 'selected':'' ?>>⏳ En attente</option>
                            <option value="annulé"     <?= $filtre_statut==='annulé'     ? 'selected':'' ?>>❌ Annulé</option>
                        </select>
                    </div>
                    <div class="f-champ">
                        <label>Du</label>
                        <input type="date" name="date_debut" value="<?= e($date_debut) ?>">
                    </div>
                    <div class="f-champ">
                        <label>Au</label>
                        <input type="date" name="date_fin" value="<?= e($date_fin) ?>">
                    </div>
                    <div>
                        <button type="submit" class="btn-primary" style="padding:7px 14px;font-size:13px;">Filtrer</button>
                        <a href="?tab=carnet" class="btn-outline" style="padding:7px 14px;font-size:13px;margin-left:6px;">Reset</a>
                    </div>
                </div>
            </form>

            <!-- Totaux -->
            <div style="display:flex;gap:12px;margin-bottom:16px;flex-wrap:wrap;">
                <div class="stat-box" style="flex:1;min-width:120px;">
                    <div class="nb" style="font-size:20px;"><?= number_format($total_carnet,0,',',' ') ?></div>
                    <div class="lb">Total FCFA</div>
                </div>
                <div class="stat-box" style="flex:1;min-width:120px;">
                    <div class="nb" style="font-size:20px;color:#085041;"><?= number_format($total_paye_carnet,0,',',' ') ?></div>
                    <div class="lb">Payé FCFA</div>
                </div>
                <div class="stat-box" style="flex:1;min-width:120px;">
                    <div class="nb" style="font-size:20px;color:#e53e3e;"><?= number_format($total_carnet - $total_paye_carnet,0,',',' ') ?></div>
                    <div class="lb">En attente FCFA</div>
                </div>
            </div>

            <?php if (empty($carnet)): ?>
                <div class="vide-sm">Aucune entrée trouvée.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Client</th>
                            <th>Téléphone</th>
                            <th>Service</th>
                            <th>Montant</th>
                            <th>Statut</th>
                            <th>Notes</th>
                            <th class="no-print">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($carnet as $c): ?>
                            <tr>
                                <td style="white-space:nowrap;font-size:12px;">
                                    <?= date('d/m/Y',strtotime($c['date_service'])) ?>
                                </td>
                                <td><strong><?= e($c['client_nom']) ?></strong></td>
                                <td style="font-size:13px;color:#777;"><?= e($c['client_tel'] ?: '—') ?></td>
                                <td><?= e($c['service']) ?></td>
                                <td style="font-weight:bold;color:#1D9E75;white-space:nowrap;">
                                    <?= number_format($c['montant'],0,',',' ') ?> FCFA
                                </td>
                                <td>
                                    <span class="badge-<?= $c['statut']==='payé' ? 'paye' : ($c['statut']==='annulé' ? 'annule' : 'attente') ?>">
                                        <?= $c['statut']==='payé' ? '✅ Payé' : ($c['statut']==='annulé' ? '❌ Annulé' : '⏳ En attente') ?>
                                    </span>
                                </td>
                                <td style="font-size:12px;color:#777;"><?= e($c['notes'] ?: '—') ?></td>
                                <td class="no-print">
                                    <a href="/MondeDesArtisans/carnet.php?supprimer=<?= $c['id'] ?>"
                                       class="btn-danger" style="font-size:11px;padding:3px 8px;"
                                       onclick="return confirm('Supprimer ?')">🗑️</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" style="text-align:right;font-weight:bold;font-size:13px;">Total :</td>
                            <td style="font-weight:bold;color:#1D9E75;">
                                <?= number_format($total_carnet,0,',',' ') ?> FCFA
                            </td>
                            <td colspan="3"></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
        </div>

    </div><!-- fin dash-content -->
</div><!-- fin dash-layout -->

<script>
function afficher(id, btn) {
    document.querySelectorAll('.dash-section').forEach(s => s.classList.remove('active'));
    document.querySelectorAll('.dash-nav').forEach(b => b.classList.remove('actif'));
    document.getElementById(id).classList.add('active');
    btn.classList.add('actif');
}

// Restaure l'onglet actif après filtre
window.onload = function() {
    const params = new URLSearchParams(window.location.search);
    const tab = params.get('tab');
    if (tab) {
        const btn = document.querySelector(`[onclick="afficher('${tab}',this)"]`);
        if (btn) afficher(tab, btn);
    }
}
</script>

</body>
</html>