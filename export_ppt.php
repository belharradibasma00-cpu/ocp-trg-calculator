<?php
// Hna drna b7al dashboard, 3yetna l fichier connexion direct !
require_once 'connexion.php';

// --- Récupération des filtres depuis l'URL ---
$lignes_selectionnees = isset($_GET['lignes']) ? $_GET['lignes'] : [];
$type_panne = isset($_GET['type_panne']) ? $_GET['type_panne'] : '';

$whereParts = [];
$params = [];

if (!empty($lignes_selectionnees)) {
    $placeholders = implode(',', array_fill(0, count($lignes_selectionnees), '?'));
    $whereParts[] = "e.id_ligne IN ($placeholders)";
    foreach ($lignes_selectionnees as $id_ligne) {
        $params[] = intval($id_ligne);
    }
}

if (!empty($type_panne)) {
    $whereParts[] = "p.type_panne = ?";
    $params[] = $type_panne;
}

$whereClause = count($whereParts) > 0 ? "WHERE " . implode(" AND ", $whereParts) : "";

// --- Extraction pour le tableau PowerPoint ---
try {
    $query = "SELECT p.date_panne, l.nom_lignes as ligne, p.type_panne, e.nom_equipement, p.duree 
              FROM pannes p
              JOIN equipements e ON p.id_equipement = e.id
              JOIN lignes l ON e.id_ligne = l.id
              $whereClause
              ORDER BY p.date_panne DESC LIMIT 15";
              
    $stmt = $connexion->prepare($query);
    $stmt->execute($params);
    $donnees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    die("Erreur Requête SQL : " . $e->getMessage());
}

// --- Extraction pour l'évolution mensuelle ---
$moisLabels = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];
$heuresParMois = array_fill(0, 12, 0);
try {
    $queryEvol = "SELECT MONTH(p.date_panne) as mois, SUM(p.duree) as heures_arret 
                  FROM pannes p 
                  JOIN equipements e ON p.id_equipement = e.id
                  JOIN lignes l ON e.id_ligne = l.id
                  $whereClause GROUP BY MONTH(p.date_panne)";
    $stmtEvol = $connexion->prepare($queryEvol);
    $stmtEvol->execute($params);
    foreach ($stmtEvol->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $heuresParMois[intval($row['mois']) - 1] = round($row['heures_arret'], 1);
    }
} catch (Exception $e) {}

// --- Configuration des en-têtes PowerPoint ---
header("Content-Type: application/vnd.ms-powerpoint; charset=utf-8");
header("Content-Disposition: attachment; filename=Rapport_TRG_OCP_" . date('Y-m-d') . ".ppt");
header("Pragma: no-cache");
header("Expires: 0");
echo "\xEF\xBB\xBF"; // UTF-8 pour les accents
?>
<html xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:p="urn:schemas-microsoft-com:office:powerpoint" xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<style>
    body { font-family: 'Segoe UI', Arial, sans-serif; background-color: #F4F7F6; }
    .slide { background: white; border: 3px solid #00594C; width: 900px; height: 600px; padding: 40px; margin-bottom: 30px; box-sizing: border-box; position: relative; page-break-after: always; }
    h2 { color: #00594C; font-size: 26px; border-bottom: 4px solid #7AB800; padding-bottom: 10px; margin-top: 0; }
    .footer-slide { position: absolute; bottom: 20px; left: 40px; right: 40px; display: flex; justify-content: space-between; font-size: 12px; color: #777; border-top: 1px solid #ddd; padding-top: 10px; }
    .chart-container { display: flex; align-items: flex-end; height: 250px; border-left: 3px solid #333; border-bottom: 3px solid #333; padding: 10px; margin-top: 40px; position: relative; }
    .bar-wrapper { display: flex; flex-direction: column; align-items: center; flex: 1; height: 100%; justify-content: flex-end; }
    .bar { width: 40px; background-color: #7AB800; text-align: center; color: white; font-weight: bold; font-size: 11px; padding-top: 5px; border-radius: 4px 4px 0 0; }
    .bar-label { font-size: 12px; font-weight: bold; margin-top: 8px; color: #333; }
    .seuil-line { position: absolute; left: 0; right: 0; bottom: 125px; border-top: 2px dashed #FF0000; z-index: 10; }
    .seuil-text { position: absolute; right: 10px; bottom: 130px; color: #FF0000; font-size: 12px; font-weight: bold; }
    table { width: 100%; border-collapse: collapse; margin-top: 20px; }
    th { background-color: #00594C; color: white; padding: 10px; text-align: left; }
    td { padding: 10px; border: 1px solid #ddd; font-size: 14px; }
    .badge { background: #7AB800; color: white; padding: 3px 8px; border-radius: 4px; font-weight: bold; }
</style>
</head>
<body>

    <div class="slide">
        <div style="margin-top: 80px; text-align: center;">
            <h1 style="color: #00594C; font-size: 42px; margin-bottom: 10px;">📊 RAPPORT DE PERFORMANCE TRG</h1>
            <h3 style="color: #7AB800; font-size: 22px; margin-top: 0;">Direction de l'Exploitation - OCP</h3>
        </div>
        <div style="background: #eef5f2; border-left: 6px solid #00594C; padding: 25px; margin-top: 80px; border-radius: 4px;">
            <h4 style="margin-top: 0; color: #00594C;">🔍 Filtres appliqués :</h4>
            <p style="font-size: 16px; margin: 5px 0;"><b>Type de Maintenance :</b> <?= !empty($type_panne) ? htmlspecialchars($type_panne) : 'Tous les types' ?></p>
        </div>
        <div class="footer-slide"><span>OCP Dashboard</span><span>Page 1</span></div>
    </div>

    <div class="slide">
        <h2>📈 Évolution Cumul Heures Arrêt par Mois</h2>
        <div class="chart-container">
            <div class="seuil-line"></div>
            <div class="seuil-text">Seuil Limite (100h)</div>
            <?php for($i=0; $i<12; $i++): 
                $h = $heuresParMois[$i];
                $heightPercent = min(($h / 200) * 100, 100); 
            ?>
                <div class="bar-wrapper">
                    <div class="bar" style="height: <?= max($heightPercent, 5) ?>%; background-color: <?= $h > 100 ? '#d9534f' : '#7AB800' ?>;">
                        <?= $h > 0 ? $h : '' ?>
                    </div>
                    <div class="bar-label"><?= $moisLabels[$i] ?></div>
                </div>
            <?php endfor; ?>
        </div>
        <div class="footer-slide"><span>OCP Dashboard</span><span>Page 2</span></div>
    </div>

    <div class="slide">
        <h2>📋 Liste des Derniers Arrêts Enregistrés</h2>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Ligne</th>
                    <th>Type de Maintenance</th>
                    <th>Équipement</th>
                    <th>Durée (Hrs)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($donnees) > 0): ?>
                    <?php foreach ($donnees as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['date_panne']) ?></td>
                            <td><span class="badge"><?= htmlspecialchars($row['ligne']) ?></span></td>
                            <td><?= htmlspecialchars($row['type_panne']) ?></td>
                            <td><?= htmlspecialchars($row['nom_equipement']) ?></td>
                            <td style="font-weight: bold; color: #d9534f;"><?= number_format($row['duree'], 2, '.', '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="text-align: center; color: #999;">Aucune donnée disponible pour ces filtres.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <div class="footer-slide"><span>OCP Dashboard</span><span>Page 3</span></div>
    </div>

</body>
</html>