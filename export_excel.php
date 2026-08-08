<?php
// Connexion à la base de données (on utilise le même fichier que le reste du site,
// pas une connexion codée en dur avec un faux nom de base)
require_once 'connexion.php';
$connexion->exec("SET NAMES utf8mb4");

/**
 * Corrige les valeurs mal encodées (ex: "M?canique" -> "Mécanique")
 */
function nettoyer($txt) {
    if (!$txt) return '';
    return str_replace(
        ['M?canique', 'R?gulation', 'Electrique', 'm?canique', 'r?gulation'],
        ['Mécanique', 'Régulation', 'Électrique', 'Mécanique', 'Régulation'],
        $txt
    );
}

// --- Récupération des filtres depuis l'URL (mêmes noms que dashboard.php) ---
$selectedAteliers = isset($_GET['ateliers']) && is_array($_GET['ateliers']) ? $_GET['ateliers'] : [];
$selectedMaintenances = isset($_GET['maintenances']) && is_array($_GET['maintenances']) ? $_GET['maintenances'] : [];

// --- Construction de la table de correspondance des variantes mal encodées ---
// (identique à la logique de dashboard.php, pour que l'export corresponde exactement
// aux mêmes lignes que celles affichées à l'écran)
$stmtMetiers = $connexion->query("SELECT DISTINCT type_panne FROM pannes WHERE type_panne IS NOT NULL AND type_panne != ''");
$rawMetiers = $stmtMetiers ? $stmtMetiers->fetchAll(PDO::FETCH_COLUMN) : [];
$mapMetierRaw = [];
foreach ($rawMetiers as $raw) {
    $normalise = nettoyer(trim($raw));
    if ($normalise === '') continue;
    if (!isset($mapMetierRaw[$normalise])) {
        $mapMetierRaw[$normalise] = [];
    }
    $mapMetierRaw[$normalise][] = $raw;
}

$whereParts = [];
$params = [];

if (!empty($selectedAteliers)) {
    $placeholders = implode(',', array_fill(0, count($selectedAteliers), '?'));
    $whereParts[] = "l.nom_lignes IN ($placeholders)";
    foreach ($selectedAteliers as $nom_atelier) {
        $params[] = $nom_atelier;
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

$whereClause = count($whereParts) > 0 ? "WHERE " . implode(" AND ", $whereParts) : "";

// --- Requête d'extraction des pannes ---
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
    die("Erreur d'extraction : " . $e->getMessage());
}

// Headers pour forcer le téléchargement du fichier Excel
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=Rapport_Arrets_OCP_" . date('Y-m-d') . ".xls");
header("Pragma: no-cache");
header("Expires: 0");

// Bom UTF-8 pour corriger le bug des points d'interrogation (?) f Excel
echo "\xEF\xBB\xBF"; 
?>
<table border="1">
    <thead>
        <tr style="background-color: #00594C; color: white; font-weight: bold;">
            <th>Date</th>
            <th>Ligne</th>
            <th>Corps de Métier</th>
            <th>Équipement</th>
            <th>Durée (Hrs)</th>
        </tr>
    </thead>
    <tbody>
        <?php if (count($donnees) > 0): ?>
            <?php foreach ($donnees as $row): ?>
                <tr>
                    <td><?= htmlspecialchars($row['date_panne']) ?></td>
                    <td><?= htmlspecialchars($row['ligne']) ?></td>
                    <td><?= htmlspecialchars(nettoyer($row['type_panne'])) ?></td>
                    <td><?= htmlspecialchars(nettoyer($row['nom_equipement'])) ?></td>
                    <td><?= number_format($row['duree'], 2, '.', '') ?></td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="5" style="text-align: center;">Aucune donnée trouvée pour ces filtres.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>