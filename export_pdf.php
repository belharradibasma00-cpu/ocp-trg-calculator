<?php
// On appelle la connexion directement comme pour le PPT
require_once 'connexion.php';

// --- RÉCUPÉRATION DES FILTRES ---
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

// --- CALCUL DES KPIs POUR LE PDF ---
try {
    $queryKPI = "SELECT COUNT(p.id) as total_arrets, SUM(p.duree) as total_heures 
                 FROM pannes p
                 JOIN equipements e ON p.id_equipement = e.id
                 $whereClause";
    $stmtKPI = $connexion->prepare($queryKPI);
    $stmtKPI->execute($params);
    $kpi = $stmtKPI->fetch(PDO::FETCH_ASSOC);

    $totalArrets = $kpi['total_arrets'] ?? 0;
    $totalHeures = $kpi['total_heures'] ?? 0;
    $mttr = $totalArrets > 0 ? round($totalHeures / $totalArrets, 2) : 0;
} catch (Exception $e) {}

// --- EXTRACTION DES DONNÉES POUR LE TABLEAU ---
try {
    $query = "SELECT p.date_panne, l.nom_lignes as ligne, p.type_panne, e.nom_equipement, p.duree 
              FROM pannes p
              JOIN equipements e ON p.id_equipement = e.id
              JOIN lignes l ON e.id_ligne = l.id
              $whereClause
              ORDER BY p.date_panne DESC";
              
    $stmt = $connexion->prepare($query);
    $stmt->execute($params);
    $donnees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    die("Erreur Requête SQL : " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Rapport PDF - OCP</title>
    <style>
        /* Styles spécifiques pour l'impression A4 */
        @page { size: A4 portrait; margin: 15mm; }
        body { font-family: 'Segoe UI', Helvetica, Arial, sans-serif; color: #333; margin: 0; padding: 0; background-color: #fff; }
        
        .header { border-bottom: 4px solid #7AB800; padding-bottom: 10px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: flex-end; }
        .header h1 { color: #00594C; margin: 0; font-size: 28px; text-transform: uppercase; }
        .header p { margin: 5px 0 0 0; color: #666; font-size: 12px; }
        
        .filters-box { background-color: #F4F7F6; border-left: 4px solid #00594C; padding: 15px; margin-bottom: 25px; border-radius: 4px; }
        .filters-box h4 { margin-top: 0; color: #00594C; font-size: 14px; margin-bottom: 10px; }
        .filters-box p { margin: 4px 0; font-size: 13px; }

        .kpi-container { display: flex; justify-content: space-between; margin-bottom: 25px; }
        .kpi-card { width: 31%; border: 1px solid #ddd; padding: 15px; border-radius: 6px; text-align: center; }
        .kpi-card span { display: block; font-size: 11px; font-weight: bold; color: #777; text-transform: uppercase; margin-bottom: 5px; }
        .kpi-card strong { font-size: 22px; color: #00594C; }
        .kpi-card.warning strong { color: #f0ad4e; }
        .kpi-card.info strong { color: #5bc0de; }

        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 12px; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background-color: #00594C; color: white; font-weight: bold; border-bottom: 2px solid #004036; -webkit-print-color-adjust: exact; color-adjust: exact; }
        tr:nth-child(even) { background-color: #f9f9f9; -webkit-print-color-adjust: exact; color-adjust: exact; }
        .duree { font-weight: bold; color: #d9534f; }
        
        .footer { text-align: center; font-size: 10px; color: #999; margin-top: 30px; border-top: 1px solid #eee; padding-top: 10px; }

        /* Masquer le bouton d'impression quand on génère le PDF */
        @media print {
            .no-print { display: none !important; }
        }
    </style>
</head>
<body onload="window.print()">

    <div class="header">
        <div>
            <h1>Rapport de Performance TRG</h1>
            <p>Direction de l'Exploitation - Groupe OCP</p>
        </div>
        <div style="text-align: right;">
            <p><strong>Date d'exportation :</strong> <?= date('d/m/Y à H:i') ?></p>
            <button class="no-print" onclick="window.print()" style="margin-top:10px; padding:8px 15px; background:#00594C; color:white; border:none; border-radius:4px; cursor:pointer; font-weight:bold;">🖨️ Télécharger le PDF</button>
        </div>
    </div>

    <div class="filters-box">
        <h4>🔍 Critères de l'extraction :</h4>
        <p><b>Lignes sélectionnées :</b> <?= !empty($lignes_selectionnees) ? count($lignes_selectionnees) . " ligne(s) ciblée(s)" : 'Toutes les lignes' ?></p>
        <p><b>Type de Maintenance :</b> <?= !empty($type_panne) ? htmlspecialchars($type_panne) : 'Tous les types' ?></p>
    </div>

    <div class="kpi-container">
        <div class="kpi-card border-success">
            <span>Nombre Total d'Arrêts</span>
            <strong><?= $totalArrets ?></strong>
        </div>
        <div class="kpi-card warning">
            <span>Heures Totales d'Arrêt</span>
            <strong><?= number_format($totalHeures, 2, '.', '') ?> Hrs</strong>
        </div>
        <div class="kpi-card info">
            <span>MTTR (Moyenne)</span>
            <strong><?= $mttr ?> Hrs/Panne</strong>
        </div>
    </div>

    <h3 style="color: #00594C; font-size: 16px; margin-bottom: 10px;">📋 Liste détaillée des arrêts enregistrés :</h3>
    <table>
        <thead>
            <tr>
                <th>Date d'arrêt</th>
                <th>Ligne</th>
                <th>Type de panne</th>
                <th>Équipement concerné</th>
                <th>Durée (Hrs)</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($donnees) > 0): ?>
                <?php foreach ($donnees as $row): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['date_panne']) ?></td>
                        <td><strong><?= htmlspecialchars($row['ligne']) ?></strong></td>
                        <td><?= htmlspecialchars($row['type_panne']) ?></td>
                        <td><?= htmlspecialchars($row['nom_equipement']) ?></td>
                        <td class="duree"><?= number_format($row['duree'], 2, '.', '') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5" style="text-align: center; color: #999; font-style: italic;">Aucune donnée trouvée pour les filtres sélectionnés.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="footer">
        Document généré automatiquement par l'application de Gestion des Pannes OCP © <?= date('Y') ?>
    </div>

</body>
</html>