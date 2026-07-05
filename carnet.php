<?php
require_once 'config.php';
requiertArtisan();

$artisan_id = $_SESSION['artisan_id'];
$erreur     = '';
$succes     = '';

// ------------------------------------------------
//  Ajout d'une entrée
// ------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter'])) {
    $client_nom  = trim($_POST['client_nom']  ?? '');
    $client_tel  = trim($_POST['client_tel']  ?? '');
    $service     = trim($_POST['service']     ?? '');
    $montant     = (float)($_POST['montant']  ?? 0);
    $date_service= trim($_POST['date_service']?? '');
    $statut      = $_POST['statut']           ?? 'en attente';
    $notes       = trim($_POST['notes']       ?? '');

    if (empty($client_nom) || empty($service) || empty($date_service)) {
        $erreur = "Nom du client, service et date sont obligatoires.";
    } else {
        $pdo->prepare("
            INSERT INTO carnet (artisan_id, client_nom, client_tel, service, montant, date_service, statut, notes)
            VALUES (?,?,?,?,?,?,?,?)
        ")->execute([$artisan_id, $client_nom, $client_tel, $service, $montant, $date_service, $statut, $notes]);
        $succes = "Entrée ajoutée au carnet !";
    }
}

// ------------------------------------------------
//  Suppression
// ------------------------------------------------
if (isset($_GET['supprimer'])) {
    $id = (int)$_GET['supprimer'];
    $stmt = $pdo->prepare("SELECT id FROM carnet WHERE id = ? AND artisan_id = ?");
    $stmt->execute([$id, $artisan_id]);
    if ($stmt->fetch()) {
        $pdo->prepare("DELETE FROM carnet WHERE id = ?")->execute([$id]);
        $succes = "Entrée supprimée.";
    }
}

// ------------------------------------------------
//  Modification du statut
// ------------------------------------------------
if (isset($_GET['statut']) && isset($_GET['id'])) {
    $id     = (int)$_GET['id'];
    $statut = $_GET['statut'];
    if (in_array($statut, ['payé','en attente','annulé'])) {
        $stmt = $pdo->prepare("SELECT id FROM carnet WHERE id = ? AND artisan_id = ?");
        $stmt->execute([$id, $artisan_id]);
        if ($stmt->fetch()) {
            $pdo->prepare("UPDATE carnet SET statut = ? WHERE id = ?")->execute([$statut, $id]);
            $succes = "Statut mis à jour.";
        }
    }
}

// ------------------------------------------------
//  Filtres et recherche
// ------------------------------------------------
$recherche = trim($_GET['q']      ?? '');
$filtre_statut = trim($_GET['filtre_statut'] ?? '');
$filtre_date_debut = trim($_GET['date_debut'] ?? '');
$filtre_date_fin   = trim($_GET['date_fin']   ?? '');

$sql    = "SELECT * FROM carnet WHERE artisan_id = ?";
$params = [$artisan_id];

if ($recherche !== '') {
    $sql .= " AND (client_nom LIKE ? OR service LIKE ? OR client_tel LIKE ?)";
    $params[] = "%$recherche%";
    $params[] = "%$recherche%";
    $params[] = "%$recherche%";
}
if ($filtre_statut !== '') {
    $sql .= " AND statut = ?";
    $params[] = $filtre_statut;
}
if ($filtre_date_debut !== '') {
    $sql .= " AND date_service >= ?";
    $params[] = $filtre_date_debut;
}
if ($filtre_date_fin !== '') {
    $sql .= " AND date_service <= ?";
    $params[] = $filtre_date_fin;
}

$sql .= " ORDER BY date_service DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$entrees = $stmt->fetchAll();

// Total des montants filtrés
$total = array_sum(array_column($entrees, 'montant'));
$total_paye = array_sum(array_map(fn($e) => $e['statut'] === 'payé' ? $e['montant'] : 0, $entrees));

// Infos artisan pour le reçu
$stmt = $pdo->prepare("SELECT a.*, u.nom FROM artisans a JOIN users u ON u.id = a.user_id WHERE a.id = ?");
$stmt->execute([$artisan_id]);
$artisan = $stmt->fetch();

// Services pour la liste déroulante
$mes_services = $pdo->prepare("SELECT titre FROM services WHERE artisan_id = ?");
$mes_services->execute([$artisan_id]);
$liste_services = $mes_services->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Carnet clients — ArtiLink</title>
    <link rel="stylesheet" href="/MondeDesArtisans/style.css">
    <style>
        .badge-statut {
            display: inline-block;
            font-size: 12px;
            padding: 3px 10px;
            border-radius: 20px;
            font-weight: bold;
        }
        .badge-paye     { background: #E1F5EE; color: #085041; }
        .badge-attente  { background: #FFF3CD; color: #7D5A00; }
        .badge-annule   { background: #fde8e8; color: #c53030; }

        .filtre-barre {
            background: #fff;
            border: 1px solid #e0e0d8;
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: flex-end;
        }
        .filtre-barre .champ {
            margin: 0;
            flex: 1;
            min-width: 150px;
        }
        .filtre-barre label {
            font-size: 12px;
            font-weight: bold;
            color: #555;
            display: block;
            margin-bottom: 4px;
        }
        .filtre-barre input,
        .filtre-barre select {
            padding: 8px 10px;
            font-size: 13px;
            border: 1px solid #ccc;
            border-radius: 6px;
            width: 100%;
        }

        .totaux {
            display: flex;
            gap: 14px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .total-box {
            background: #fff;
            border: 1px solid #e0e0d8;
            border-radius: 8px;
            padding: 14px 20px;
            text-align: center;
            flex: 1;
            min-width: 140px;
        }
        .total-box .nb  { font-size: 24px; font-weight: bold; color: #1D9E75; }
        .total-box .lb  { font-size: 12px; color: #888; margin-top: 2px; }

        /* REÇU pour impression */
        @media print {
            body * { visibility: hidden; }
            #recu, #recu * { visibility: visible; }
            #recu {
                position: fixed;
                top: 0; left: 0;
                width: 100%;
                background: white;
                padding: 40px;
                font-family: Arial, sans-serif;
            }
        }
        #recu { display: none; }

        .btn-imprimer {
            background: #1a1a18;
            color: #fff;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            cursor: pointer;
            border: none;
        }
        .btn-imprimer:hover { background: #333; }

        .actions-ligne { display: flex; gap: 6px; flex-wrap: wrap; }
        .btn-statut {
            font-size: 11px;
            padding: 3px 8px;
            border-radius: 4px;
            border: 1px solid #ccc;
            cursor: pointer;
            background: #f5f5f0;
            text-decoration: none;
            color: #555;
        }
        .btn-statut:hover { background: #1D9E75; color: #fff; border-color: #1D9E75; }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<!-- REÇU caché (pour impression) -->
<div id="recu">
    <div style="text-align:center;border-bottom:2px solid #1D9E75;padding-bottom:16px;margin-bottom:20px;">
        <h2 style="color:#1D9E75;margin:0;">ArtiLink</h2>
        <p style="margin:4px 0;font-size:14px;color:#555;">Reçu de prestation</p>
    </div>
    <table style="width:100%;border-collapse:collapse;font-size:14px;">
        <tr>
            <td style="padding:6px;"><strong>Artisan :</strong></td>
            <td id="r-artisan" style="padding:6px;"></td>
            <td style="padding:6px;"><strong>Téléphone :</strong></td>
            <td id="r-tel-artisan" style="padding:6px;"></td>
        </tr>
        <tr>
            <td style="padding:6px;"><strong>Client :</strong></td>
            <td id="r-client" style="padding:6px;"></td>
            <td style="padding:6px;"><strong>Tél. client :</strong></td>
            <td id="r-tel-client" style="padding:6px;"></td>
        </tr>
        <tr>
            <td style="padding:6px;"><strong>Service :</strong></td>
            <td id="r-service" style="padding:6px;"></td>
            <td style="padding:6px;"><strong>Date :</strong></td>
            <td id="r-date" style="padding:6px;"></td>
        </tr>
        <tr>
            <td style="padding:6px;"><strong>Statut :</strong></td>
            <td id="r-statut" style="padding:6px;"></td>
            <td style="padding:6px;"><strong>Notes :</strong></td>
            <td id="r-notes" style="padding:6px;"></td>
        </tr>
    </table>
    <div style="margin-top:24px;padding:16px;background:#f5f5f0;border-radius:8px;text-align:center;">
        <div style="font-size:24px;font-weight:bold;color:#1D9E75;" id="r-montant"></div>
        <div style="font-size:12px;color:#888;margin-top:4px;">Montant total</div>
    </div>
    <div style="margin-top:40px;display:flex;justify-content:space-between;font-size:13px;color:#888;">
        <span>Généré via ArtiLink</span>
        <span id="r-date-impression"></span>
    </div>
</div>

<div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;flex-wrap:wrap;gap:12px;">
        <h2>📒 Carnet clients</h2>
        <a href="dashboard.php" class="btn-outline">← Retour</a>
    </div>

    <?php if ($succes): ?>
        <div class="alerte alerte-succes"><?= e($succes) ?></div>
    <?php endif; ?>
    <?php if ($erreur): ?>
        <div class="alerte alerte-erreur"><?= e($erreur) ?></div>
    <?php endif; ?>

    <!-- FORMULAIRE AJOUT -->
    <div class="auth-card" style="margin-bottom:28px;">
        <h3 style="margin-bottom:16px;font-size:16px;">➕ Nouvelle entrée</h3>
        <form method="POST">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
                <div class="champ">
                    <label>Nom du client *</label>
                    <input type="text" name="client_nom"
                           placeholder="Ex : Marie Dupont" required>
                </div>
                <div class="champ">
                    <label>Téléphone client</label>
                    <input type="text" name="client_tel"
                           placeholder="Ex : +228 90 00 00 00">
                </div>
                <div class="champ">
                    <label>Service fourni *</label>
                    <input type="text" name="service"
                           placeholder="Ex : Tresse africaine"
                           list="liste-services" required>
                    <datalist id="liste-services">
                        <?php foreach ($liste_services as $ls): ?>
                            <option value="<?= e($ls['titre']) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="champ">
                    <label>Montant (FCFA)</label>
                    <input type="number" name="montant"
                           placeholder="Ex : 5000" min="0" step="100">
                </div>
                <div class="champ">
                    <label>Date du service *</label>
                    <input type="date" name="date_service"
                           value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="champ">
                    <label>Statut</label>
                    <select name="statut">
                        <option value="en attente">⏳ En attente</option>
                        <option value="payé">✅ Payé</option>
                        <option value="annulé">❌ Annulé</option>
                    </select>
                </div>
            </div>
            <div class="champ">
                <label>Notes</label>
                <textarea name="notes" placeholder="Remarques, demandes spéciales..." style="min-height:70px;"></textarea>
            </div>
            <button type="submit" name="ajouter" class="btn-primary">
                Enregistrer dans le carnet
            </button>
        </form>
    </div>

    <!-- FILTRES -->
    <form method="GET" action="carnet.php">
        <div class="filtre-barre">
            <div class="champ">
                <label>🔍 Rechercher</label>
                <input type="text" name="q"
                       placeholder="Nom, service, téléphone..."
                       value="<?= e($recherche) ?>">
            </div>
            <div class="champ">
                <label>Statut</label>
                <select name="filtre_statut">
                    <option value="">Tous</option>
                    <option value="payé"      <?= $filtre_statut === 'payé'      ? 'selected' : '' ?>>✅ Payé</option>
                    <option value="en attente"<?= $filtre_statut === 'en attente'? 'selected' : '' ?>>⏳ En attente</option>
                    <option value="annulé"    <?= $filtre_statut === 'annulé'    ? 'selected' : '' ?>>❌ Annulé</option>
                </select>
            </div>
            <div class="champ">
                <label>Du</label>
                <input type="date" name="date_debut" value="<?= e($filtre_date_debut) ?>">
            </div>
            <div class="champ">
                <label>Au</label>
                <input type="date" name="date_fin" value="<?= e($filtre_date_fin) ?>">
            </div>
            <div>
                <button type="submit" class="btn-primary" style="padding:8px 16px;">Filtrer</button>
                <a href="carnet.php" class="btn-outline" style="padding:8px 16px;margin-left:6px;">Reset</a>
            </div>
        </div>
    </form>

    <!-- TOTAUX -->
    <div class="totaux">
        <div class="total-box">
            <div class="nb"><?= count($entrees) ?></div>
            <div class="lb">Entrées affichées</div>
        </div>
        <div class="total-box">
            <div class="nb"><?= number_format($total, 0, ',', ' ') ?></div>
            <div class="lb">Total FCFA</div>
        </div>
        <div class="total-box">
            <div class="nb" style="color:#085041;"><?= number_format($total_paye, 0, ',', ' ') ?></div>
            <div class="lb">Total payé FCFA</div>
        </div>
        <div class="total-box">
            <div class="nb" style="color:#e53e3e;"><?= number_format($total - $total_paye, 0, ',', ' ') ?></div>
            <div class="lb">En attente FCFA</div>
        </div>
    </div>

    <!-- LISTE -->
    <?php if (empty($entrees)): ?>
        <div class="vide">Aucune entrée trouvée.</div>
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
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($entrees as $e): ?>
                    <tr>
                        <td style="white-space:nowrap;font-size:13px;">
                            <?= date('d/m/Y', strtotime($e['date_service'])) ?>
                        </td>
                        <td><strong><?= e($e['client_nom']) ?></strong></td>
                        <td style="font-size:13px;color:#777;"><?= e($e['client_tel'] ?: '—') ?></td>
                        <td><?= e($e['service']) ?></td>
                        <td style="font-weight:bold;color:#1D9E75;white-space:nowrap;">
                            <?= number_format($e['montant'], 0, ',', ' ') ?> FCFA
                        </td>
                        <td>
                            <span class="badge-statut badge-<?= str_replace(' ', '-', $e['statut'] === 'en attente' ? 'attente' : $e['statut']) ?>">
                                <?= $e['statut'] === 'payé' ? '✅ Payé' : ($e['statut'] === 'annulé' ? '❌ Annulé' : '⏳ En attente') ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#777;max-width:150px;">
                            <?= e($e['notes'] ?: '—') ?>
                        </td>
                        <td>
                            <div class="actions-ligne">
                                <!-- Changer statut -->
                                <?php if ($e['statut'] !== 'payé'): ?>
                                    <a href="carnet.php?id=<?= $e['id'] ?>&statut=payé" class="btn-statut">✅ Payé</a>
                                <?php endif; ?>
                                <?php if ($e['statut'] !== 'en attente'): ?>
                                    <a href="carnet.php?id=<?= $e['id'] ?>&statut=en attente" class="btn-statut">⏳</a>
                                <?php endif; ?>
                                <!-- Imprimer reçu -->
                                <button class="btn-imprimer"
                                        onclick="imprimerRecu(
                                            '<?= e($artisan['nom']) ?>',
                                            '<?= e($artisan['telephone']) ?>',
                                            '<?= e($e['client_nom']) ?>',
                                            '<?= e($e['client_tel']) ?>',
                                            '<?= e($e['service']) ?>',
                                            '<?= date('d/m/Y', strtotime($e['date_service'])) ?>',
                                            '<?= $e['statut'] ?>',
                                            '<?= e($e['notes']) ?>',
                                            '<?= number_format($e['montant'], 0, ',', ' ') ?> FCFA'
                                        )">
                                    🖨️ Reçu
                                </button>
                                <!-- Supprimer -->
                                <a href="carnet.php?supprimer=<?= $e['id'] ?>"
                                   class="btn-danger" style="font-size:11px;padding:3px 8px;"
                                   onclick="return confirm('Supprimer cette entrée ?')">
                                   🗑️
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<script>
function imprimerRecu(artisan, telArtisan, client, telClient, service, date, statut, notes, montant) {
    document.getElementById('r-artisan').textContent       = artisan;
    document.getElementById('r-tel-artisan').textContent   = telArtisan || '—';
    document.getElementById('r-client').textContent        = client;
    document.getElementById('r-tel-client').textContent    = telClient || '—';
    document.getElementById('r-service').textContent       = service;
    document.getElementById('r-date').textContent          = date;
    document.getElementById('r-statut').textContent        = statut;
    document.getElementById('r-notes').textContent         = notes || '—';
    document.getElementById('r-montant').textContent       = montant;
    document.getElementById('r-date-impression').textContent = 'Imprimé le : ' + new Date().toLocaleDateString('fr-FR');
    document.getElementById('recu').style.display          = 'block';
    window.print();
    document.getElementById('recu').style.display          = 'none';
}
</script>

</body>
</html>