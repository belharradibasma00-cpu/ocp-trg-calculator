<?php
// 1. Connexion à la base de données
require_once 'connexion.php';

// Forcer le charset UTF-8mb4
$connexion->exec("SET NAMES utf8mb4"); 

/**
 * دالة لتصحيح الكلمات المعطوبة وعرضها بشكل جميل للمستخدم
 */
function formater_texte($chaine) {
    if (!$chaine) return '';
    $mal_encodes = ['M?canique', 'R?gulation', 'Electrique', 'm?canique', 'r?gulation'];
    $corrections = ['Mécanique', 'Régulation', 'Électrique', 'Mécanique', 'Régulation'];
    $chaine = str_replace($mal_encodes, $corrections, $chaine);
    return htmlspecialchars($chaine, ENT_QUOTES, 'UTF-8');
}

// --- GESTION DE LA SUPPRESSION ---
if (isset($_GET['action']) && $_GET['action'] == 'supprimer' && isset($_GET['id'])) {
    $id_panne = intval($_GET['id']);
    $stmtDelete = $connexion->prepare("DELETE FROM pannes WHERE id = ?");
    $stmtDelete->execute([$id_panne]);
    header("Location: gestion.php?msg=deleted");
    exit();
}

// --- 2. RECUPÉRATION DES FILTRES ---
$filtreAtelier     = isset($_GET['filtre_atelier']) ? trim($_GET['filtre_atelier']) : '';
$filtreMaintenance = isset($_GET['filtre_maintenance']) ? trim($_GET['filtre_maintenance']) : '';

// --- 3. REQUÊTE ULTRA-RAPIDE ET COMPATIBLE ACCENTS ---
try {
    // جلب المعدات والورشات في الذاكرة لتفادي بطء القاعدة
    $stmtEquip = $connexion->query("SELECT e.id, e.nom_equipement, l.nom_lignes FROM equipements e LEFT JOIN lignes l ON e.id_ligne = l.id");
    $equipementsMap = [];
    while ($row = $stmtEquip->fetch(PDO::FETCH_ASSOC)) {
        $equipementsMap[$row['id']] = $row;
    }

    // بناء شروط الفيلتر
    $whereParts = [];
    $params = [];

    // حل مشكل الماينتنونس (Régulation / R?gulation)
    if (!empty($filtreMaintenance)) {
        if ($filtreMaintenance == 'Mécanique') {
            $whereParts[] = "(type_panne = 'Mécanique' OR type_panne = 'M?canique' OR type_panne = 'm?canique')";
        } elseif ($filtreMaintenance == 'Régulation') {
            $whereParts[] = "(type_panne = 'Régulation' OR type_panne = 'R?gulation' OR type_panne = 'r?gulation')";
        } elseif ($filtreMaintenance == 'Électrique') {
            $whereParts[] = "(type_panne = 'Électrique' OR type_panne = 'Electrique' OR type_panne = 'E?lectrique')";
        } else {
            $whereParts[] = "type_panne = ?";
            $params[] = $filtreMaintenance;
        }
    }

    $whereClause = count($whereParts) > 0 ? "WHERE " . implode(" AND ", $whereParts) : "";
    
    // جلب البيانات الأساسية بسرعة
    $stmtPannes = $connexion->prepare("SELECT * FROM pannes $whereClause ORDER BY date_panne DESC LIMIT 1000");
    $stmtPannes->execute($params);
    $allPannesRaw = $stmtPannes->fetchAll(PDO::FETCH_ASSOC);

    // ربط وتصفية الورشات (Atelier) عبر الـ PHP لتفادي أي بلوكاج
    $pannes = [];
    foreach ($allPannesRaw as $p) {
        $id_eq = $p['id_equipement'];
        $nom_eq = isset($equipementsMap[$id_eq]) ? $equipementsMap[$id_eq]['nom_equipement'] : 'Inconnu';
        $nom_ligne = isset($equipementsMap[$id_eq]) ? $equipementsMap[$id_eq]['nom_lignes'] : 'N/A';

        // تصفية ورشة العمل (MCP, PE, DCP)
        if (!empty($filtreAtelier) && strtolower(trim($nom_ligne)) !== strtolower(trim($filtreAtelier))) {
            continue; 
        }

        $p['nom_equipement'] = $nom_eq;
        $p['nom_lignes'] = $nom_ligne;
        $pannes[] = $p;
    }

} catch (Exception $e) {
    die("Erreur de filtrage : " . $e->getMessage());
}

// --- Lignes disponibles pour le filtre (dynamique = toutes les valeurs réellement en base) ---
$stmtLignesDispo = $connexion->query("SELECT DISTINCT nom_lignes FROM lignes WHERE nom_lignes IS NOT NULL AND nom_lignes != '' ORDER BY nom_lignes");
$allAteliers = $stmtLignesDispo ? $stmtLignesDispo->fetchAll(PDO::FETCH_COLUMN) : [];
if (empty($allAteliers)) {
    $allAteliers = ['DCP', 'PE', 'MCP']; // secours si la table est vide
}

// --- Maintenances disponibles pour le filtre (dynamique, en regroupant les valeurs mal encodées) ---
$stmtMaintDispo = $connexion->query("SELECT DISTINCT type_panne FROM pannes WHERE type_panne IS NOT NULL AND type_panne != ''");
$rawMaintDispo = $stmtMaintDispo ? $stmtMaintDispo->fetchAll(PDO::FETCH_COLUMN) : [];
$vuMaintenances = [];
foreach ($rawMaintDispo as $raw) {
    $corrige = trim(str_replace(
        ['M?canique', 'R?gulation', 'Electrique', 'm?canique', 'r?gulation'],
        ['Mécanique', 'Régulation', 'Électrique', 'Mécanique', 'Régulation'],
        $raw
    ));
    if ($corrige !== '') {
        $vuMaintenances[$corrige] = true;
    }
}
$allMaintenances = array_keys($vuMaintenances);
sort($allMaintenances);
if (empty($allMaintenances)) {
    $allMaintenances = ['Mécanique', 'Électrique', 'Régulation']; // secours si la table est vide
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>OCP TRG - Gestion</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root { --ocp-dark-green: #00594C; --ocp-light-green: #7AB800; --ocp-bg-color: #F4F7F6; }
        body { background-color: var(--ocp-bg-color); font-family: 'Segoe UI', sans-serif; }
        .navbar-ocp { background-color: var(--ocp-dark-green); border-bottom: 4px solid var(--ocp-light-green); }
        .btn-ocp { background-color: var(--ocp-light-green); color: #fff; border: none; font-weight: bold; }
        .btn-ocp:hover { background-color: #629400; color: white; }
        .table-container { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .thead-ocp { background-color: var(--ocp-dark-green); color: white; }
        .btn-export-excel { background-color: #1D7344; color: white; font-weight: bold; border: none; }
        .btn-export-excel:hover { background-color: #155532; color: white; }
        .btn-export-ppt { background-color: #D24726; color: white; font-weight: bold; border: none; }
        .btn-export-ppt:hover { background-color: #A3331B; color: white; }
    </style>
</head>
<body>

    <nav class="navbar navbar-ocp navbar-dark shadow-sm py-3">
        <div class="container">
            <a class="navbar-brand fw-bold" href="dashboard.php">⚙️ OCP - Gestion Équipements & Pannes</a>
            <div class="d-flex gap-2">
                <a href="dashboard.php" class="btn btn-light btn-sm fw-bold px-3 py-2">📊 Dashboard</a>
                <a href="index.php" class="btn btn-outline-light btn-sm fw-bold px-3 py-2">📥 Importer Excel</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">

        <!-- Messages de notification (Ajout / Suppression) -->
        <?php if(isset($_GET['msg'])): ?>
            <?php if($_GET['msg'] == 'deleted'): ?>
                <div class="alert alert-danger alert-dismissible fade show fw-bold" role="alert">
                    🗑️ La panne a été supprimée avec succès.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif($_GET['msg'] == 'added'): ?>
                <div class="alert alert-success alert-dismissible fade show fw-bold" role="alert">
                    ✅ La nouvelle panne a été ajoutée avec succès.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <div class="card p-4 mb-4 border-0 shadow-sm bg-white">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold m-0 text-secondary">🔍 Filtrer par Colonne (Excel)</h5>
                
                <!-- Les boutons avec le nouveau bouton Ajouter -->
                <div class="d-flex gap-2">
                    <a href="dashboard.php" class="btn btn-sm btn-outline-secondary fw-bold">◀ Retour Dashboard</a>
                    <a href="ajouter.php" class="btn btn-sm btn-primary fw-bold" style="background-color: var(--ocp-light-green); border: none;">➕ Ajouter une Ligne</a>
                    <a href="export_excel.php?filtre_atelier=<?= $filtreAtelier ?>&filtre_maintenance=<?= $filtreMaintenance ?>" class="btn btn-sm btn-export-excel">🟢 Export Excel</a>
                    <a href="export_ppt.php?filtre_atelier=<?= $filtreAtelier ?>&filtre_maintenance=<?= $filtreMaintenance ?>" class="btn btn-sm btn-export-ppt">🔴 Export PowerPoint</a>
                </div>
            </div>

            <form method="GET" action="gestion.php" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small fw-bold">🏢 Ligne :</label>
                    <select name="filtre_atelier" class="form-select">
                        <option value="">-- Tous --</option>
                        <?php foreach ($allAteliers as $a): ?>
                            <option value="<?= $a ?>" <?= ($filtreAtelier == $a) ? 'selected' : '' ?>><?= $a ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">🛠️ Maintenance :</label>
                    <select name="filtre_maintenance" class="form-select">
                        <option value="">-- Toutes --</option>
                        <?php foreach ($allMaintenances as $m): ?>
                            <option value="<?= $m ?>" <?= ($filtreMaintenance == $m) ? 'selected' : '' ?>><?= $m ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-ocp flex-grow-1">Filtrer</button>
                    <?php if(!empty($filtreAtelier) || !empty($filtreMaintenance)): ?>
                        <a href="gestion.php" class="btn btn-secondary">❌ Vider</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="table-container bg-white">
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle">
                    <thead class="thead-ocp">
                        <tr>
                            <th>ID</th>
                            <th>Date</th>
                            <th>Équipement</th>
                            <th>Ligne</th>
                            <th>Maintenance</th>
                            <th>Durée (Hrs)</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(count($pannes) > 0): ?>
                            <?php foreach ($pannes as $p): ?>
                                <tr>
                                    <td><strong>#<?= $p['id'] ?></strong></td>
                                    <td><?= date('d/m/Y', strtotime($p['date_panne'])) ?></td>
                                    <td><span class="badge bg-secondary p-2"><?= formater_texte($p['nom_equipement']) ?></span></td>
                                    
                                    <td class="fw-bold text-success"><?= formater_texte($p['nom_lignes']) ?></td>
                                    
                                    <td>
                                        <span class="badge bg-info text-dark fw-bold px-2 py-1">
                                            ⚙️ <?= formater_texte($p['type_panne']) ?>
                                        </span>
                                    </td>
                                    
                                    <td class="text-danger fw-bold"><?= round($p['duree'], 2) ?> Hrs</td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm">
                                            <a href="editer.php?id=<?= $p['id'] ?>" class="btn btn-warning">✏️</a>
                                            <a href="gestion.php?action=supprimer&id=<?= $p['id'] ?>" onclick="return confirm('Êtes-vous sûr de vouloir supprimer cette ligne ?');" class="btn btn-danger">🗑️</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">Aucune donnée trouvée pour ce filtre.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>