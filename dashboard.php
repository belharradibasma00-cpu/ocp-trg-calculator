<?php

require_once 'connexion.php';
$connexion->exec("SET NAMES utf8mb4");

// Seuil limite (Heures Cumulées) : modifiable par l'utilisateur via le bouton "Seuil"
$seuil_limite_valeur = isset($_GET['seuil']) && is_numeric($_GET['seuil']) ? floatval($_GET['seuil']) : 15000;

// Seuil / objectif TRG (%) : modifiable par l'utilisateur via le bouton "Seuil TRG"
$seuil_trg_valeur = isset($_GET['seuil_trg']) && is_numeric($_GET['seuil_trg']) ? floatval($_GET['seuil_trg']) : 85;

// Nombre d'heures théoriques disponibles par atelier et par an (fonctionnement continu 24/7).
$heures_dispo_atelier_an = 8760;

function nettoyer($txt) {
    if (!$txt) return '';
    return str_replace(
        ['M?canique', 'R?gulation', 'Electrique', 'm?canique', 'r?gulation'], 
        ['Mécanique', 'Régulation', 'Électrique', 'Mécanique', 'Régulation'], 
        $txt
    );
}

/**
 * Clé de regroupement insensible aux caractères mal encodés
 */
function cle_regroupement($txt) {
    $txt = trim($txt);
    $accentues = ['é', 'è', 'ê', 'ë', 'É', 'È', 'Ê', 'Ë', 'à', 'â', 'À', 'Â', 'ù', 'û', 'Ù', 'Û', 'î', 'ï', 'Î', 'Ï', 'ô', 'Ô', 'ç', 'Ç'];
    $txt = str_replace($accentues, '#', $txt);
    $txt = str_replace('?', '#', $txt);
    return mb_strtolower($txt, 'UTF-8');
}

/**
 * Génère les champs cachés pour conserver les filtres actifs
 */
function render_hidden_filtres($selectedAteliers, $selectedMaintenances, $typeEvenement, $periode, $anneeSelectionnee, $seuilLimiteValeur, $seuilTrgValeur, $dateDebutTableau, $dateFinTableau, $sauf = []) {
    $html = '';
    if (!in_array('ateliers', $sauf)) {
        foreach ($selectedAteliers as $at) {
            $html .= '<input type="hidden" name="ateliers[]" value="' . htmlspecialchars($at) . '">' . "\n";
        }
    }
    if (!in_array('maintenances', $sauf)) {
        foreach ($selectedMaintenances as $m) {
            $html .= '<input type="hidden" name="maintenances[]" value="' . htmlspecialchars($m) . '">' . "\n";
        }
    }
    if (!in_array('type_evenement', $sauf)) {
        $html .= '<input type="hidden" name="type_evenement" value="' . htmlspecialchars($typeEvenement) . '">' . "\n";
    }
    if (!in_array('periode', $sauf)) {
        $html .= '<input type="hidden" name="periode" value="' . htmlspecialchars($periode) . '">' . "\n";
    }
    if (!in_array('annee', $sauf)) {
        $html .= '<input type="hidden" name="annee" value="' . htmlspecialchars($anneeSelectionnee) . '">' . "\n";
    }
    if (!in_array('seuil', $sauf)) {
        $html .= '<input type="hidden" name="seuil" value="' . htmlspecialchars($seuilLimiteValeur) . '">' . "\n";
    }
    if (!in_array('seuil_trg', $sauf)) {
        $html .= '<input type="hidden" name="seuil_trg" value="' . htmlspecialchars($seuilTrgValeur) . '">' . "\n";
    }
    if (!in_array('dates', $sauf)) {
        $html .= '<input type="hidden" name="date_debut" value="' . htmlspecialchars($dateDebutTableau) . '">' . "\n";
        $html .= '<input type="hidden" name="date_fin" value="' . htmlspecialchars($dateFinTableau) . '">' . "\n";
    }
    return $html;
}

// --- Ateliers ---
$stmtAteliers = $connexion->query("SELECT DISTINCT nom_lignes FROM lignes WHERE nom_lignes IS NOT NULL AND nom_lignes != '' ORDER BY nom_lignes");
$tousAteliers = $stmtAteliers ? $stmtAteliers->fetchAll(PDO::FETCH_COLUMN) : [];
if (empty($tousAteliers)) {
    $tousAteliers = ['DCP', 'MCP', 'PE', 'PPI', 'PPII', 'PS4', 'PSII', 'PSIII'];
}
$selectedAteliers = isset($_GET['ateliers']) && is_array($_GET['ateliers']) ? $_GET['ateliers'] : [];
$nbAteliersConsiderees = !empty($selectedAteliers) ? count($selectedAteliers) : count($tousAteliers);

// --- Corps de Métier ---
$stmtMetiers = $connexion->query("SELECT DISTINCT type_panne FROM pannes WHERE type_panne IS NOT NULL AND type_panne != ''");
$rawMetiers = $stmtMetiers ? $stmtMetiers->fetchAll(PDO::FETCH_COLUMN) : [];

$groupesMetiers = [];
foreach ($rawMetiers as $raw) {
    $raw = trim($raw);
    if ($raw === '') continue;
    $cle = cle_regroupement($raw);
    if (!isset($groupesMetiers[$cle])) {
        $groupesMetiers[$cle] = [];
    }
    $groupesMetiers[$cle][] = $raw;
}

$mapMetierRaw = [];
foreach ($groupesMetiers as $cle => $variantes) {
    usort($variantes, function ($a, $b) {
        return substr_count($a, '?') - substr_count($b, '?');
    });
    $mapMetierRaw[$variantes[0]] = $variantes;
}
$tousMetiers = array_keys($mapMetierRaw);
sort($tousMetiers);
if (empty($tousMetiers)) {
    $tousMetiers = ['Mécanique', 'Électrique', 'Régulation'];
}
$selectedMaintenances = isset($_GET['maintenances']) && is_array($_GET['maintenances']) ? $_GET['maintenances'] : [];

// --- Filtrage spécifique par Type d'événement ---
$typeEvenement = isset($_GET['type_evenement']) && in_array($_GET['type_evenement'], ['tous', 'panne', 'arret']) ? $_GET['type_evenement'] : 'panne';

// Période d'analyse
$periode = isset($_GET['periode']) && in_array($_GET['periode'], ['semaine', 'mois', 'annee']) ? $_GET['periode'] : 'mois';
$anneeSelectionnee = isset($_GET['annee']) && is_numeric($_GET['annee']) ? intval($_GET['annee']) : intval(date('Y'));

// Dates tableau d'historique
function estDateValide($d) {
    if (!$d) return false;
    $parties = explode('-', $d);
    if (count($parties) !== 3) return false;
    return checkdate(intval($parties[1]), intval($parties[2]), intval($parties[0]));
}
$dateDebutTableau = isset($_GET['date_debut']) && estDateValide($_GET['date_debut']) ? $_GET['date_debut'] : date('Y-m-d');
$dateFinTableau = isset($_GET['date_fin']) && estDateValide($_GET['date_fin']) ? $_GET['date_fin'] : $dateDebutTableau;
if ($dateDebutTableau > $dateFinTableau) {
    $tmpDate = $dateDebutTableau;
    $dateDebutTableau = $dateFinTableau;
    $dateFinTableau = $tmpDate;
}

// Pagination
$pageSize = 15;
$currentPage = isset($_GET['page']) && is_numeric($_GET['page']) && intval($_GET['page']) >= 1 ? intval($_GET['page']) : 1;
$offset = ($currentPage - 1) * $pageSize;

// Construction de la clause WHERE SQL
$whereParts = [];
$params = [];

if (!empty($selectedAteliers)) {
    $inClause = implode(',', array_fill(0, count($selectedAteliers), '?'));
    $whereParts[] = "l.nom_lignes IN ($inClause)";
    foreach ($selectedAteliers as $at) {
        $params[] = $at;
    }
}

if (!empty($selectedMaintenances)) {
    $orParts = [];
    foreach ($selectedMaintenances as $maint) {
        $variantes = isset($mapMetierRaw[$maint]) ? $mapMetierRaw[$maint] : [$maint];
        $inClauseMaint = implode(',', array_fill(0, count($variantes), '?'));
        $orParts[] = "p.type_panne IN ($inClauseMaint)";
        foreach ($variantes as $v) {
            $params[] = $v;
        }
    }
    if (!empty($orParts)) {
        $whereParts[] = "(" . implode(" OR ", $orParts) . ")";
    }
}

// Condition si filtrage par Pannes ou Arrêts
if ($typeEvenement === 'panne') {
    $whereParts[] = "(p.type_panne NOT LIKE '%Arrêt%' AND p.type_panne NOT LIKE '%Arret%')";
} elseif ($typeEvenement === 'arret') {
    $whereParts[] = "(p.type_panne LIKE '%Arrêt%' OR p.type_panne LIKE '%Arret%')";
}

$whereClause = !empty($whereParts) ? "WHERE " . implode(" AND ", $whereParts) : "";

$whereForYearParts = $whereParts;
$whereForYearParts[] = "YEAR(p.date_panne) = ?";
$whereClauseAnnee = "WHERE " . implode(" AND ", $whereForYearParts);
$paramsAnnee = $params;
$paramsAnnee[] = $anneeSelectionnee;

// Statistiques KPI
$sqlStats = "SELECT COUNT(p.id) as total_pannes, SUM(p.duree) as total_duree 
             FROM pannes p
             LEFT JOIN equipements e ON p.id_equipement = e.id
             LEFT JOIN lignes l ON e.id_ligne = l.id
             $whereClause";
$stmtStats = $connexion->prepare($sqlStats);
$stmtStats->execute($params);
$stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

$totalPannes = $stats['total_pannes'] ?? 0;
$totalDuree = $stats['total_duree'] ?? 0;

// TRG / Taux de Disponibilité lié aux pannes & arrêts
$stmtYearsCount = $connexion->prepare("SELECT COUNT(DISTINCT YEAR(p.date_panne)) as nb
    FROM pannes p
    LEFT JOIN equipements e ON p.id_equipement = e.id
    LEFT JOIN lignes l ON e.id_ligne = l.id
    $whereClause");
$stmtYearsCount->execute($params);
$nbAnneesPeriode = max(1, intval($stmtYearsCount->fetch(PDO::FETCH_ASSOC)['nb'] ?? 0));

$heuresDispoPeriodeGlobale = $heures_dispo_atelier_an * max(1, $nbAteliersConsiderees) * $nbAnneesPeriode;
$trgPannes = $heuresDispoPeriodeGlobale > 0 ? (($heuresDispoPeriodeGlobale - $totalDuree) / $heuresDispoPeriodeGlobale) * 100 : 0;
$trgPannes = max(0, min(100, $trgPannes));

// Top Equipements
$sqlTopEquip = "SELECT e.nom_equipement, SUM(p.duree) as total_duree
                FROM pannes p
                LEFT JOIN equipements e ON p.id_equipement = e.id
                LEFT JOIN lignes l ON e.id_ligne = l.id
                $whereClause
                GROUP BY e.nom_equipement
                ORDER BY total_duree DESC
                LIMIT 7";
$stmtTopEquip = $connexion->prepare($sqlTopEquip);
$stmtTopEquip->execute($params);
$topEquipRaw = $stmtTopEquip->fetchAll(PDO::FETCH_ASSOC);

$equipLabels = [];
$equipData = [];
foreach ($topEquipRaw as $row) {
    $equipLabels[] = nettoyer($row['nom_equipement'] ?? 'Inconnu');
    $equipData[] = round($row['total_duree'], 2);
}

// Données Cumulées
$cumulLabels = [];
$cumulData = [];
$cumulDateDebuts = [];
$cumulDateFins = [];

if ($periode == 'semaine') {
    $sqlCumul = "SELECT WEEK(p.date_panne, 1) as p_val, SUM(p.duree) as total_duree
                 FROM pannes p
                 LEFT JOIN equipements e ON p.id_equipement = e.id
                 LEFT JOIN lignes l ON e.id_ligne = l.id
                 $whereClauseAnnee
                 GROUP BY WEEK(p.date_panne, 1)
                 ORDER BY p_val";
    $stmtCumul = $connexion->prepare($sqlCumul);
    $stmtCumul->execute($paramsAnnee);
    $cumulRaw = $stmtCumul->fetchAll(PDO::FETCH_ASSOC);

    $cumulBuckets = array_fill(1, 52, 0);
    foreach ($cumulRaw as $row) {
        $s = intval($row['p_val']);
        if ($s >= 1 && $s <= 52) {
            $cumulBuckets[$s] = round($row['total_duree'], 2);
        }
    }
    foreach ($cumulBuckets as $semaine => $val) {
        $cumulLabels[] = 'S' . $semaine;
        $cumulData[] = $val;
        try {
            $dtDebutSemaine = new DateTime();
            $dtDebutSemaine->setISODate($anneeSelectionnee, $semaine);
            $dtFinSemaine = clone $dtDebutSemaine;
            $dtFinSemaine->modify('+6 days');
            $cumulDateDebuts[] = $dtDebutSemaine->format('Y-m-d');
            $cumulDateFins[] = $dtFinSemaine->format('Y-m-d');
        } catch (Exception $e) {
            $cumulDateDebuts[] = $anneeSelectionnee . '-01-01';
            $cumulDateFins[] = $anneeSelectionnee . '-12-31';
        }
    }
} elseif ($periode == 'annee') {
    $sqlCumul = "SELECT YEAR(p.date_panne) as p_val, SUM(p.duree) as total_duree
                 FROM pannes p
                 LEFT JOIN equipements e ON p.id_equipement = e.id
                 LEFT JOIN lignes l ON e.id_ligne = l.id
                 $whereClause
                 GROUP BY YEAR(p.date_panne)
                 ORDER BY p_val";
    $stmtCumul = $connexion->prepare($sqlCumul);
    $stmtCumul->execute($params);
    $cumulRaw = $stmtCumul->fetchAll(PDO::FETCH_ASSOC);

    foreach ($cumulRaw as $row) {
        $y = intval($row['p_val']);
        $cumulLabels[] = strval($y);
        $cumulData[] = round($row['total_duree'], 2);
        $cumulDateDebuts[] = $y . '-01-01';
        $cumulDateFins[] = $y . '-12-31';
    }
} else { // mois
    $sqlCumul = "SELECT MONTH(p.date_panne) as p_val, SUM(p.duree) as total_duree
                 FROM pannes p
                 LEFT JOIN equipements e ON p.id_equipement = e.id
                 LEFT JOIN lignes l ON e.id_ligne = l.id
                 $whereClauseAnnee
                 GROUP BY MONTH(p.date_panne)
                 ORDER BY p_val";
    $stmtCumul = $connexion->prepare($sqlCumul);
    $stmtCumul->execute($paramsAnnee);
    $cumulRaw = $stmtCumul->fetchAll(PDO::FETCH_ASSOC);

    $moisNoms = ['', 'Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];
    $cumulBuckets = array_fill(1, 12, 0);
    foreach ($cumulRaw as $row) {
        $m = intval($row['p_val']);
        if ($m >= 1 && $m <= 12) {
            $cumulBuckets[$m] = round($row['total_duree'], 2);
        }
    }
    foreach ($cumulBuckets as $m => $val) {
        $cumulLabels[] = $moisNoms[$m];
        $cumulData[] = $val;
        $dDebutMois = sprintf('%04d-%02d-01', $anneeSelectionnee, $m);
        $cumulDateDebuts[] = $dDebutMois;
        $cumulDateFins[] = date('Y-m-t', strtotime($dDebutMois));
    }
}

// Graphe TRG Pannes par année
$heuresDispoAnnuelles = $heures_dispo_atelier_an * max(1, $nbAteliersConsiderees);
$sqlTrg = "SELECT YEAR(p.date_panne) as annee, SUM(p.duree) as total_duree
           FROM pannes p
           LEFT JOIN equipements e ON p.id_equipement = e.id
           LEFT JOIN lignes l ON e.id_ligne = l.id
           $whereClause
           GROUP BY YEAR(p.date_panne)
           ORDER BY annee";
$stmtTrg = $connexion->prepare($sqlTrg);
$stmtTrg->execute($params);
$trgRaw = $stmtTrg->fetchAll(PDO::FETCH_ASSOC);

$trgLabels = [];
$trgData = [];
$trgDateDebuts = [];
$trgDateFins = [];
foreach ($trgRaw as $row) {
    $dureeAnnee = floatval($row['total_duree']);
    $trgVal = $heuresDispoAnnuelles > 0 ? (($heuresDispoAnnuelles - $dureeAnnee) / $heuresDispoAnnuelles) * 100 : 0;
    $trgLabels[] = strval($row['annee']);
    $trgData[] = round(max(0, min(100, $trgVal)), 2);
    $trgDateDebuts[] = $row['annee'] . '-01-01';
    $trgDateFins[] = $row['annee'] . '-12-31';
}

// Années disponibles
$stmtYears = $connexion->query("SELECT DISTINCT YEAR(date_panne) as annee FROM pannes WHERE date_panne IS NOT NULL ORDER BY annee DESC");
$anneesDisponibles = $stmtYears ? $stmtYears->fetchAll(PDO::FETCH_COLUMN) : [];
if (empty($anneesDisponibles)) {
    $anneesDisponibles = [intval(date('Y'))];
}

// Données du tableau d'historique
$whereTableParts = $whereParts;
$whereTableParts[] = "DATE(p.date_panne) BETWEEN ? AND ?";
$whereClauseTable = "WHERE " . implode(" AND ", $whereTableParts);
$paramsTable = $params;
$paramsTable[] = $dateDebutTableau;
$paramsTable[] = $dateFinTableau;

$sqlCountTable = "SELECT COUNT(*) as total
                  FROM pannes p
                  LEFT JOIN equipements e ON p.id_equipement = e.id
                  LEFT JOIN lignes l ON e.id_ligne = l.id
                  $whereClauseTable";
$stmtCountTable = $connexion->prepare($sqlCountTable);
$stmtCountTable->execute($paramsTable);
$totalRowsTable = intval($stmtCountTable->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
$totalPagesTable = max(1, ceil($totalRowsTable / $pageSize));

$sqlTable = "SELECT l.nom_lignes, e.nom_equipement, p.type_panne, p.date_panne, p.duree
             FROM pannes p
             LEFT JOIN equipements e ON p.id_equipement = e.id
             LEFT JOIN lignes l ON e.id_ligne = l.id
             $whereClauseTable
             ORDER BY p.date_panne DESC
             LIMIT $pageSize OFFSET $offset";
$stmtTable = $connexion->prepare($sqlTable);
$stmtTable->execute($paramsTable);
$tableRows = $stmtTable->fetchAll(PDO::FETCH_ASSOC);

// JSON variables
$jsEquipLabels = json_encode($equipLabels);
$jsEquipData = json_encode($equipData);
$jsCumulLabels = json_encode($cumulLabels);
$jsCumulData = json_encode($cumulData);
$jsCumulDateDebuts = json_encode($cumulDateDebuts);
$jsCumulDateFins = json_encode($cumulDateFins);
$jsTrgLabels = json_encode($trgLabels);
$jsTrgData = json_encode($trgData);
$jsTrgDateDebuts = json_encode($trgDateDebuts);
$jsTrgDateFins = json_encode($trgDateFins);

$getParamsSansPage = $_GET;
unset($getParamsSansPage['page']);
$queryStringSansPage = http_build_query($getParamsSansPage);
$queryString = $_SERVER['QUERY_STRING'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Dashboard OCP - Indicateurs de Performance</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --ocp-dark: #00594C;
            --ocp-light: #7AB800;
            --ocp-bg: #F4F7F6;
        }
        body {
            background-color: var(--ocp-bg);
            font-family: 'Segoe UI', Arial, sans-serif;
            color: #333;
        }
        .navbar-ocp {
            background-color: var(--ocp-dark);
            border-bottom: 4px solid var(--ocp-light);
        }
        .filter-card {
            background: #fff;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            border: none;
            padding: 20px;
        }
        .btn-apply {
            background-color: var(--ocp-light);
            border-color: var(--ocp-light);
            color: white;
            font-weight: bold;
        }
        .btn-apply:hover {
            background-color: #689a00;
            border-color: #689a00;
            color: white;
        }
        .kpi-card {
            background: #fff;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.04);
            border-left: 6px solid #ccc;
        }
        .kpi-title {
            color: #7a828a;
            font-size: 13px;
            text-transform: uppercase;
            font-weight: bold;
            margin-bottom: 8px;
        }
        .kpi-val {
            font-size: 32px;
            font-weight: 800;
            margin: 0;
        }
        .chart-card {
            background: #fff;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            padding: 20px;
            margin-bottom: 25px;
        }
        .periode-box .btn-check:checked + label.btn-periode {
            background-color: var(--ocp-dark);
            border-color: var(--ocp-dark);
            color: #fff;
        }
        .btn-periode {
            border: 1px solid #d0d7d4;
            color: #4a5568;
            font-weight: 600;
        }
        .btn-seuil {
            background-color: #fff;
            border: 1px solid #e2e8e5;
            color: #4a5568;
            font-weight: 600;
            font-size: 13px;
        }
        .btn-seuil:hover {
            background-color: #f4f7f6;
        }
        .table-arrets thead th {
            background-color: var(--ocp-dark);
            color: #fff;
            font-size: 13px;
            text-transform: uppercase;
            border: none;
        }
        .table-arrets tbody tr:hover {
            background-color: #f4f9f4;
        }
        .dropdown-menu li:hover {
            background-color: #f8faf9;
        }
        /* Curseur "main" sur les graphes cliquables (filtrage par période) */
        #heuresCumuleesChart, #trgChart {
            cursor: pointer;
        }
    </style>
</head>
<body>

    <!-- 1️⃣ NAVBAR HEADER -->
    <nav class="navbar navbar-ocp navbar-dark py-3 mb-4 shadow-sm">
        <div class="container-fluid px-4 d-flex justify-content-between align-items-center">
            <span class="navbar-brand fw-bold fs-4 d-flex align-items-center gap-2">
                📊 Indicateurs de Performance - OCP
            </span>
            <a href="gestion.php" class="btn btn-outline-light fw-bold px-3 py-2 border-2">
                📋 Gestion des pannes
            </a>
        </div>
    </nav>

    <div class="container-fluid px-4">

        <?php if (isset($_GET['import_msg'])): ?>
            <?php if ($_GET['import_msg'] === 'succes'): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                    ✅ Import réussi : <strong><?= intval($_GET['nb'] ?? 0) ?></strong> enregistrement(s) importé(s)<?php if (!empty($_GET['ignorees'])): ?>, <?= intval($_GET['ignorees']) ?> ligne(s) ignorée(s)<?php endif; ?>.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
                </div>
            <?php else: ?>
                <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                    ❌ Échec de l'import <?php if (!empty($_GET['detail'])): ?> : <?= htmlspecialchars($_GET['detail']) ?><?php endif; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- 2️⃣ FILTRES DE RECHERCHE ACTIFS -->
        <form method="GET" action="dashboard.php" class="mb-4" id="formFiltres">
            <div class="filter-card">
                <h5 class="fw-bold mb-3 d-flex align-items-center gap-2" style="color: #4a5568;">
                    🔍 Filtres de Recherche Actifs
                </h5>
                
                <div class="row g-3 align-items-end">
                    
                    <!-- 1. Dropdown Lignes -->
                    <div class="col-lg-6">
                        <label class="fw-bold mb-2 small text-secondary d-block">📂 Sélection des Lignes :</label>
                        <div class="dropdown w-100">
                            <button class="btn btn-outline-secondary dropdown-toggle w-100 text-start d-flex justify-content-between align-items-center bg-white py-2 shadow-sm" 
                                    type="button" id="dropdownAteliers" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                                <span>Choisir les lignes (<?= !empty($selectedAteliers) ? count($selectedAteliers) : 'Tous' ?>)</span>
                            </button>
                            <ul class="dropdown-menu w-100 p-3 shadow" aria-labelledby="dropdownAteliers" style="max-height: 280px; overflow-y: auto;">
                                <?php foreach ($tousAteliers as $atelierItem): ?>
                                    <?php $checked = in_array($atelierItem, $selectedAteliers) ? 'checked' : ''; ?>
                                    <li class="mb-1 p-1 rounded">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="ateliers[]" value="<?= htmlspecialchars($atelierItem) ?>" id="check_atelier_<?= htmlspecialchars($atelierItem) ?>" <?= $checked ?>>
                                            <label class="form-check-label fw-semibold small w-100 cursor-pointer" for="check_atelier_<?= htmlspecialchars($atelierItem) ?>">
                                                <?= htmlspecialchars($atelierItem) ?>
                                            </label>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>

                    <!-- 2. Dropdown Corps de Métier -->
                    <div class="col-lg-6">
                        <label class="fw-bold mb-2 small text-secondary d-block">🛠️ Corps de Métier :</label>
                        <div class="dropdown w-100">
                            <button class="btn btn-outline-secondary dropdown-toggle w-100 text-start d-flex justify-content-between align-items-center bg-white py-2 shadow-sm" 
                                    type="button" id="dropdownMetiers" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                                <span>Choisir les métiers (<?= !empty($selectedMaintenances) ? count($selectedMaintenances) : 'Tous' ?>)</span>
                            </button>
                            <ul class="dropdown-menu w-100 p-3 shadow" aria-labelledby="dropdownMetiers" style="max-height: 280px; overflow-y: auto;">
                                <?php foreach ($tousMetiers as $metierItem): ?>
                                    <?php $checked = in_array($metierItem, $selectedMaintenances) ? 'checked' : ''; ?>
                                    <li class="mb-1 p-1 rounded">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="maintenances[]" value="<?= htmlspecialchars($metierItem) ?>" id="check_maint_<?= htmlspecialchars($metierItem) ?>" <?= $checked ?>>
                                            <label class="form-check-label fw-semibold small w-100 cursor-pointer" for="check_maint_<?= htmlspecialchars($metierItem) ?>">
                                                <?= htmlspecialchars($metierItem) ?>
                                            </label>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>

                <hr class="my-3">

                <!-- Période, Type d'événement et Année -->
                <div class="row g-3 align-items-end periode-box">
                    
                    <div class="col-lg-5">
                        <label class="fw-bold mb-2 small text-secondary d-block">📅 Période d'Analyse :</label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="periode" id="periode_semaine" value="semaine" autocomplete="off" <?= $periode == 'semaine' ? 'checked' : '' ?>>
                            <label class="btn btn-periode px-2 py-2" for="periode_semaine">Semaine</label>

                            <input type="radio" class="btn-check" name="periode" id="periode_mois" value="mois" autocomplete="off" <?= $periode == 'mois' ? 'checked' : '' ?>>
                            <label class="btn btn-periode px-2 py-2" for="periode_mois">Mois</label>

                            <input type="radio" class="btn-check" name="periode" id="periode_annee" value="annee" autocomplete="off" <?= $periode == 'annee' ? 'checked' : '' ?>>
                            <label class="btn btn-periode px-2 py-2" for="periode_annee">Année</label>
                        </div>
                    </div>

                    <!-- NOUVEAU : Type d'événement -->
                    <div class="col-lg-4">
                        <label class="fw-bold mb-2 small text-secondary d-block">⚠️ Type d'événement :</label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="type_evenement" id="type_tous" value="tous" autocomplete="off" <?= $typeEvenement == 'tous' ? 'checked' : '' ?>>
                            <label class="btn btn-periode px-2 py-2" for="type_tous">Tous</label>

                            <input type="radio" class="btn-check" name="type_evenement" id="type_panne" value="panne" autocomplete="off" <?= $typeEvenement == 'panne' ? 'checked' : '' ?>>
                            <label class="btn btn-periode px-2 py-2" for="type_panne">Pannes</label>

                            <input type="radio" class="btn-check" name="type_evenement" id="type_arret" value="arret" autocomplete="off" <?= $typeEvenement == 'arret' ? 'checked' : '' ?>>
                            <label class="btn btn-periode px-2 py-2" for="type_arret">Arrêts</label>
                        </div>
                    </div>

                    <div class="col-lg-3" id="anneeSelectWrapper">
                        <label class="fw-bold mb-2 small text-secondary d-block">🗓️ Année :</label>
                        <select name="annee" class="form-select py-2 fw-semibold">
                            <?php foreach ($anneesDisponibles as $an): ?>
                                <option value="<?= $an ?>" <?= $anneeSelectionnee == $an ? 'selected' : '' ?>><?= $an ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?= render_hidden_filtres($selectedAteliers, $selectedMaintenances, $typeEvenement, $periode, $anneeSelectionnee, $seuil_limite_valeur, $seuil_trg_valeur, $dateDebutTableau, $dateFinTableau, ['ateliers', 'maintenances', 'periode', 'annee', 'type_evenement']) ?>
            </div>
        </form>

        <!-- 3️⃣ HEADER & EXPORTS -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h3 class="fw-bold m-0 text-dark d-flex align-items-center gap-2">
                    📈 Tableau de Bord TRG (Pannes)
                </h3>
                <span class="text-secondary small">Analyse personnalisée avec filtres actifs</span>
            </div>
            
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <form action="import.php" method="POST" enctype="multipart/form-data" class="d-flex align-items-center gap-1 bg-white p-1 rounded shadow-sm border">
                    <input type="file" name="file" class="form-control form-control-sm" style="max-width: 200px;" required>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold px-3">📥 Import</button>
                </form>

                <a href="export_excel.php?<?= $queryString ?>" class="btn btn-success fw-bold d-flex align-items-center gap-1 px-3" style="background-color: #107c41; border-color: #107c41;">
                    📊 Exporter Rapport Excel
                </a>
                <a href="export_ppt.php?<?= $queryString ?>" class="btn text-white fw-bold d-flex align-items-center gap-1 px-3" style="background-color: #ffb300; border-color: #ffb300;">
                    📊 Exporter PowerPoint
                </a>
                <a href="export_pdf.php?<?= $queryString ?>" class="btn btn-danger fw-bold d-flex align-items-center gap-1 px-3">
                    📕 Rapport PDF
                </a>
            </div>
        </div>

        <!-- 4️⃣ KPI CARDS -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="kpi-card" style="border-left-color: #00594C;">
                    <div class="kpi-title">NOMBRE TOTAL D'ÉVÉNEMENTS</div>
                    <div class="kpi-val" style="color: #00594C;"><?= $totalPannes ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="kpi-card" style="border-left-color: #fbc02d;">
                    <div class="kpi-title">HEURES TOTALES D'ARRÊT</div>
                    <div class="kpi-val" style="color: #fbc02d;"><?= number_format($totalDuree, 2, '.', '') ?> <span class="fs-5 text-muted">Hrs</span></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="kpi-card" style="border-left-color: #00bcd4;">
                    <div class="kpi-title">TRG (%)</div>
                    <div class="kpi-val" style="color: #00bcd4;"><?= number_format($trgPannes, 2, '.', '') ?> <span class="fs-5 text-muted">%</span></div>
                </div>
            </div>
        </div>

        <!-- 5️⃣ CHARTS SECTION -->
        <div class="row g-4 mb-4">
            <!-- Chart 1: Top Equipments -->
            <div class="col-md-6">
                <div class="chart-card">
                    <h6 class="fw-bold mb-3" style="color: #4a5568;">📊 Heures d'arrêt par Équipement</h6>
                    <div style="position: relative; height: 350px;">
                        <canvas id="topEquipChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Chart 2: Cumulative Hours -->
            <div class="col-md-6">
                <div class="chart-card">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <h6 class="fw-bold m-0" style="color: #4a5568;">
                            📊 Heures Cumulées vs Seuil Limite
                            <span class="text-muted small fw-normal">
                                (<?= $periode == 'annee' ? 'par Année' : ($periode == 'semaine' ? 'par Semaine' : 'par Mois') ?>)
                            </span>
                        </h6>
                        <button type="button" class="btn btn-seuil btn-sm" data-bs-toggle="modal" data-bs-target="#modalSeuil">
                            ⚙️ Seuil (<?= $seuil_limite_valeur ?>h)
                        </button>
                    </div>
                    <div style="position: relative; height: 350px;">
                        <canvas id="heuresCumuleesChart"></canvas>
                    </div>
                    <div class="text-muted small text-center mt-2">💡 Cliquez sur une barre pour filtrer le tableau sur cette période</div>
                </div>
            </div>
        </div>

        <!-- 6️⃣ TRG & DETAILED TABLE -->
        <div class="row g-4 mb-4">
            <!-- TRG Chart -->
            <div class="col-md-6">
                <div class="chart-card">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold m-0" style="color: #4a5568;">📈 Évolution TRG (%) par Année</h6>
                        <button type="button" class="btn btn-seuil btn-sm" data-bs-toggle="modal" data-bs-target="#modalSeuilTrg">
                            ⚙️ Seuil TRG (<?= $seuil_trg_valeur ?>%)
                        </button>
                    </div>
                    <div style="position: relative; height: 350px;">
                        <canvas id="trgChart"></canvas>
                    </div>
                    <div class="text-muted small text-center mt-2">💡 Cliquez sur une année pour filtrer le tableau sur cette année</div>
                </div>
            </div>

            <!-- Table section -->
            <div class="col-md-6">
                <div class="chart-card">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <h6 class="fw-bold m-0" style="color: #4a5568;">📋 Historique des Événements</h6>
                        <form method="GET" action="dashboard.php" class="d-flex gap-2 align-items-center">
                            <input type="date" name="date_debut" class="form-control form-control-sm" value="<?= htmlspecialchars($dateDebutTableau) ?>">
                            <input type="date" name="date_fin" class="form-control form-control-sm" value="<?= htmlspecialchars($dateFinTableau) ?>">
                            <?= render_hidden_filtres($selectedAteliers, $selectedMaintenances, $typeEvenement, $periode, $anneeSelectionnee, $seuil_limite_valeur, $seuil_trg_valeur, $dateDebutTableau, $dateFinTableau, ['dates']) ?>
                            <button type="submit" class="btn btn-sm btn-primary">Filtrer</button>
                        </form>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover table-arrets align-middle">
                            <thead>
                                <tr>
                                    <th>Ligne</th>
                                    <th>Équipement</th>
                                    <th>Type Panne</th>
                                    <th>Date</th>
                                    <th>Durée (h)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($tableRows)): ?>
                                    <?php foreach ($tableRows as $row): ?>
                                        <tr>
                                            <td>
                                                <span class="badge bg-secondary opacity-75">
                                                    <?= htmlspecialchars($row['nom_lignes'] ?? 'N/A') ?>
                                                </span>
                                            </td>
                                            <td class="fw-bold text-dark">
                                                <?= htmlspecialchars(nettoyer($row['nom_equipement'] ?? 'N/A')) ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars(nettoyer($row['type_panne'] ?? 'N/A')) ?>
                                            </td>
                                            <td>
                                                <?= !empty($row['date_panne']) ? date('d/m/Y H:i', strtotime($row['date_panne'])) : '-' ?>
                                            </td>
                                            <td class="fw-bold text-danger">
                                                <?= number_format(floatval($row['duree']), 2, '.', '') ?> h
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="text-center py-4 text-muted">
                                            ⚠️ Aucun enregistrement pour la période sélectionnée.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($totalPagesTable > 1): ?>
                        <nav class="d-flex justify-content-between align-items-center mt-3">
                            <small class="text-muted">
                                Page <strong><?= $currentPage ?></strong> sur <strong><?= $totalPagesTable ?></strong> (Total : <?= $totalRowsTable ?>)
                            </small>
                            <ul class="pagination pagination-sm m-0">
                                <li class="page-item <?= ($currentPage <= 1) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="dashboard.php?<?= $queryStringSansPage ?>&page=<?= $currentPage - 1 ?>">Précédent</a>
                                </li>
                                <?php for ($p = 1; $p <= $totalPagesTable; $p++): ?>
                                    <li class="page-item <?= ($p == $currentPage) ? 'active' : '' ?>">
                                        <a class="page-link" href="dashboard.php?<?= $queryStringSansPage ?>&page=<?= $p ?>"><?= $p ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= ($currentPage >= $totalPagesTable) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="dashboard.php?<?= $queryStringSansPage ?>&page=<?= $currentPage + 1 ?>">Suivant</a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    </div>

    <!-- Modales de configuration -->
    <div class="modal fade" id="modalSeuil" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="GET" action="dashboard.php">
                    <div class="modal-header bg-dark text-white">
                        <h5 class="modal-title">⚙️ Ajuster le Seuil Limite (Heures)</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label fw-bold">Valeur du Seuil (en Heures) :</label>
                        <input type="number" step="100" name="seuil" class="form-control form-control-lg" value="<?= $seuil_limite_valeur ?>" required>
                        <?= render_hidden_filtres($selectedAteliers, $selectedMaintenances, $typeEvenement, $periode, $anneeSelectionnee, $seuil_limite_valeur, $seuil_trg_valeur, $dateDebutTableau, $dateFinTableau, ['seuil']) ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-primary">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalSeuilTrg" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="GET" action="dashboard.php">
                    <div class="modal-header bg-dark text-white">
                        <h5 class="modal-title">⚙️ Ajuster l'Objectif TRG (%)</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label fw-bold">Objectif TRG (%) :</label>
                        <input type="number" step="0.5" min="0" max="100" name="seuil_trg" class="form-control form-control-lg" value="<?= $seuil_trg_valeur ?>" required>
                        <?= render_hidden_filtres($selectedAteliers, $selectedMaintenances, $typeEvenement, $periode, $anneeSelectionnee, $seuil_limite_valeur, $seuil_trg_valeur, $dateDebutTableau, $dateFinTableau, ['seuil_trg']) ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-primary">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <script>
    document.addEventListener("DOMContentLoaded", function () {
        const equipLabels = <?= $jsEquipLabels ?>;
        const equipData = <?= $jsEquipData ?>;
        
        const cumulLabels = <?= $jsCumulLabels ?>;
        const cumulData = <?= $jsCumulData ?>;
        const cumulDateDebuts = <?= $jsCumulDateDebuts ?>;
        const cumulDateFins = <?= $jsCumulDateFins ?>;
        const seuilLimite = <?= floatval($seuil_limite_valeur) ?>;
        
        const trgLabels = <?= $jsTrgLabels ?>;
        const trgData = <?= $jsTrgData ?>;
        const trgDateDebuts = <?= $jsTrgDateDebuts ?>;
        const trgDateFins = <?= $jsTrgDateFins ?>;
        const seuilTrg = <?= floatval($seuil_trg_valeur) ?>;

        // Auto-soumission du formulaire de filtres : dès qu'on coche/décoche une case,
        // change la période, l'année ou le type d'événement, le formulaire se soumet tout seul.
        const formFiltres = document.getElementById('formFiltres');
        if (formFiltres) {
            formFiltres.querySelectorAll('input[type="checkbox"], input[type="radio"], select').forEach(function (el) {
                el.addEventListener('change', function () {
                    formFiltres.submit();
                });
            });
        }

        // Navigue vers dashboard.php en conservant tous les filtres actifs, mais en imposant
        // la plage de dates cliquée sur un graphe (et en réinitialisant la pagination du tableau)
        function navigateWithDates(dateDebut, dateFin) {
            const params = new URLSearchParams(window.location.search);
            params.set('date_debut', dateDebut);
            params.set('date_fin', dateFin);
            params.delete('page');
            window.location.href = 'dashboard.php?' + params.toString();
        }

        // 1. Chart: Top Equipments
        const ctxEquip = document.getElementById('topEquipChart').getContext('2d');
        new Chart(ctxEquip, {
            type: 'bar',
            data: {
                labels: equipLabels,
                datasets: [{
                    label: "Durée d'arrêt (h)",
                    data: equipData,
                    backgroundColor: '#00594C',
                    borderRadius: 6
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { beginAtZero: true, grid: { color: '#e2e8e5' } },
                    y: { grid: { display: false } }
                }
            }
        });

        // 2. Chart: Cumul Heures
        const ctxCumul = document.getElementById('heuresCumuleesChart').getContext('2d');
        new Chart(ctxCumul, {
            type: 'bar',
            data: {
                labels: cumulLabels,
                datasets: [
                    {
                        type: 'bar',
                        label: "Heures d'arrêt",
                        data: cumulData,
                        backgroundColor: '#7AB800',
                        borderRadius: 4
                    },
                    {
                        type: 'line',
                        label: `Seuil Max (${seuilLimite} h)`,
                        data: Array(cumulLabels.length).fill(seuilLimite),
                        borderColor: '#dc3545',
                        borderWidth: 2,
                        borderDash: [6, 6],
                        pointRadius: 0,
                        fill: false
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                onClick: (evt, elements, chart) => {
                    const points = chart.getElementsAtEventForMode(evt, 'index', { intersect: false }, true);
                    if (points.length > 0) {
                        const idx = points[0].index;
                        navigateWithDates(cumulDateDebuts[idx], cumulDateFins[idx]);
                    }
                },
                plugins: { legend: { position: 'bottom' } },
                scales: {
                    y: { beginAtZero: true, grid: { color: '#e2e8e5' } },
                    x: { grid: { display: false } }
                }
            }
        });

        // 3. Chart: TRG
        const ctxTrg = document.getElementById('trgChart').getContext('2d');
        new Chart(ctxTrg, {
            type: 'line',
            data: {
                labels: trgLabels,
                datasets: [
                    {
                        label: 'TRG (%)',
                        data: trgData,
                        borderColor: '#00bcd4',
                        backgroundColor: 'rgba(0, 188, 212, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.3,
                        pointRadius: 5
                    },
                    {
                        label: `Objectif TRG (${seuilTrg}%)`,
                        data: Array(trgLabels.length).fill(seuilTrg),
                        borderColor: '#ff9800',
                        borderWidth: 2,
                        borderDash: [5, 5],
                        pointRadius: 0,
                        fill: false
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                onClick: (evt, elements, chart) => {
                    const points = chart.getElementsAtEventForMode(evt, 'index', { intersect: false }, true);
                    if (points.length > 0) {
                        const idx = points[0].index;
                        navigateWithDates(trgDateDebuts[idx], trgDateFins[idx]);
                    }
                },
                plugins: { legend: { position: 'bottom' } },
                scales: {
                    y: { 
                        min: 0, 
                        max: 100,
                        ticks: { callback: value => value + '%' },
                        grid: { color: '#e2e8e5' }
                    },
                    x: { grid: { display: false } }
                }
            }
        });
    });
    </script>
</body>
</html>