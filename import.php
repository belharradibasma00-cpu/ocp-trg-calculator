<?php
// Import du fichier Excel (.xlsx) ou CSV (.csv) exporté depuis le suivi des arrêts.
require_once 'connexion.php';
$connexion->exec("SET NAMES utf8mb4");

set_time_limit(300);
@ini_set('memory_limit', '256M');

// ============================================================
// 0) S'assurer que la colonne 'categorie_arret' existe sur pannes
//    (stocke Panne / Arrêts Planifiés / Révision / Génie civil / Annulé / ...)
// ============================================================
try {
    $stmtCheckCol = $connexion->query("SHOW COLUMNS FROM pannes LIKE 'categorie_arret'");
    if ($stmtCheckCol->rowCount() == 0) {
        $connexion->exec("ALTER TABLE pannes ADD COLUMN categorie_arret VARCHAR(50) NULL AFTER type_panne");
    }
} catch (Exception $e) {
    // Si l'ALTER échoue (droits insuffisants...), on continue : categorie_arret ne sera simplement pas renseignée.
}

// ============================================================
// 1) Réception du fichier
// ============================================================
if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $codeErreur = $_FILES['file']['error'] ?? 'inconnu';
    header("Location: dashboard.php?import_msg=erreur&detail=" . urlencode("Échec de l'upload (code $codeErreur). Vérifiez la taille du fichier (upload_max_filesize / post_max_size dans php.ini)."));
    exit();
}

$cheminTmp = $_FILES['file']['tmp_name'];
$nomOriginal = $_FILES['file']['name'];
$extension = strtolower(pathinfo($nomOriginal, PATHINFO_EXTENSION));

// ============================================================
// 2) Lecture du fichier -> tableau de lignes (chaque ligne = tableau de cellules indexé par colonne)
// ============================================================
function lireCsv($chemin) {
    $lignes = [];
    $handle = fopen($chemin, 'r');
    if (!$handle) return $lignes;

    // Détecter le séparateur (';' ou ',') sur la première ligne
    $premiereLigne = fgets($handle);
    rewind($handle);
    $separateur = (substr_count($premiereLigne, ';') >= substr_count($premiereLigne, ',')) ? ';' : ',';

    while (($ligne = fgetcsv($handle, 0, $separateur)) !== false) {
        // Les exports Excel en CSV sont souvent en Windows-1252 : on force l'UTF-8
        $ligne = array_map(function ($cellule) {
            if ($cellule === null) return '';
            if (!mb_check_encoding($cellule, 'UTF-8')) {
                $cellule = @mb_convert_encoding($cellule, 'UTF-8', 'Windows-1252');
            }
            return $cellule;
        }, $ligne);
        $lignes[] = $ligne;
    }
    fclose($handle);
    return $lignes;
}

/**
 * Lecteur XLSX minimaliste (sans dépendance externe), basé sur ZipArchive + SimpleXML.
 * Lit uniquement la première feuille du classeur (xl/worksheets/sheet1.xml).
 */
function lireXlsx($chemin) {
    $lignes = [];
    $zip = new ZipArchive();
    if ($zip->open($chemin) !== true) {
        return $lignes;
    }

    // Chaînes partagées
    $sharedStrings = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $sharedObj = simplexml_load_string($sharedXml);
        if ($sharedObj !== false) {
            foreach ($sharedObj->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string) $si->t;
                } else {
                    $texte = '';
                    if (isset($si->r)) {
                        foreach ($si->r as $r) {
                            $texte .= (string) $r->t;
                        }
                    }
                    $sharedStrings[] = $texte;
                }
            }
        }
    }

    $feuilleXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    if ($feuilleXml === false) {
        $zip->close();
        return $lignes;
    }
    $feuilleObj = simplexml_load_string($feuilleXml);
    $zip->close();

    if ($feuilleObj === false || !isset($feuilleObj->sheetData->row)) {
        return $lignes;
    }

    foreach ($feuilleObj->sheetData->row as $row) {
        $ligneCells = [];
        $colSuivante = 0;
        foreach ($row->c as $c) {
            $ref = (string) $c['r'];
            preg_match('/^([A-Z]+)/', $ref, $m);
            $colReelle = 0;
            if (!empty($m[1])) {
                foreach (str_split($m[1]) as $lettre) {
                    $colReelle = $colReelle * 26 + (ord($lettre) - 64);
                }
                $colReelle -= 1; // index base 0
            } else {
                $colReelle = $colSuivante;
            }

            while ($colSuivante < $colReelle) {
                $ligneCells[$colSuivante] = '';
                $colSuivante++;
            }

            $valeur = '';
            if (isset($c->v)) {
                $valeurBrute = (string) $c->v;
                $type = (string) $c['t'];
                if ($type === 's') {
                    $valeur = isset($sharedStrings[intval($valeurBrute)]) ? $sharedStrings[intval($valeurBrute)] : '';
                } else {
                    $valeur = $valeurBrute;
                }
            }
            $ligneCells[$colReelle] = $valeur;
            $colSuivante = $colReelle + 1;
        }
        $lignes[] = $ligneCells;
    }

    return $lignes;
}

if ($extension === 'csv') {
    $toutesLesLignes = lireCsv($cheminTmp);
} elseif ($extension === 'xlsx') {
    if (!class_exists('ZipArchive')) {
        header("Location: dashboard.php?import_msg=erreur&detail=" . urlencode("L'extension PHP 'zip' n'est pas activée : impossible de lire les fichiers .xlsx. Activez-la dans php.ini, ou exportez votre fichier en .csv."));
        exit();
    }
    $toutesLesLignes = lireXlsx($cheminTmp);
} else {
    header("Location: dashboard.php?import_msg=erreur&detail=" . urlencode("Format '.$extension' non supporté. Utilisez un fichier .xlsx ou .csv."));
    exit();
}

if (empty($toutesLesLignes)) {
    header("Location: dashboard.php?import_msg=erreur&detail=" . urlencode("Le fichier est vide ou n'a pas pu être lu."));
    exit();
}

// ============================================================
// 3) Détection automatique de la ligne d'en-têtes
//    On utilise la colonne "Ligne" (LN, LS, AP, AP1/2, AP3/4...) comme référence de ligne de production,
//    et non la colonne "Atelier".
// ============================================================
$colonnesAttendues = [
    'ligne'       => ['ligne'],
    'maintenance' => ['maintenance'],
    'date'        => ['date'],
    'duree'       => ['durée', 'duree'],
    'equipement'  => ['equipement', 'équipement'],
    'arrets'      => ['arrêts', 'arrets'],
];

$indexColonnes = [];
$ligneEnteteIdx = -1;

foreach ($toutesLesLignes as $i => $ligne) {
    $trouves = 0;
    $tmpIndex = [];
    foreach ($ligne as $j => $cellule) {
        $celluleNorm = mb_strtolower(trim($cellule), 'UTF-8');
        foreach ($colonnesAttendues as $cle => $variantes) {
            if (isset($tmpIndex[$cle])) continue;
            if (in_array($celluleNorm, $variantes, true)) {
                $tmpIndex[$cle] = $j;
                $trouves++;
            }
        }
    }
    if ($trouves >= 4) {
        $ligneEnteteIdx = $i;
        $indexColonnes = $tmpIndex;
        break;
    }
}

if ($ligneEnteteIdx === -1) {
    header("Location: dashboard.php?import_msg=erreur&detail=" . urlencode("Impossible de trouver la ligne d'en-têtes (Ligne / Maintenance / Date / Durée / Equipement) dans le fichier."));
    exit();
}

// ============================================================
// 4) Import ligne par ligne
// ============================================================
$stmtFindLigne = $connexion->prepare("SELECT id FROM lignes WHERE nom_lignes = ?");
$stmtInsertLigne = $connexion->prepare("INSERT INTO lignes (nom_lignes) VALUES (?)");

$stmtFindEquip = $connexion->prepare("SELECT id FROM equipements WHERE nom_equipement = ? AND id_ligne = ?");
$stmtInsertEquip = $connexion->prepare("INSERT INTO equipements (nom_equipement, id_ligne) VALUES (?, ?)");

$colonneCategorieOk = true;
try {
    $stmtInsertPanne = $connexion->prepare("INSERT INTO pannes (id_equipement, date_panne, duree, type_panne, categorie_arret) VALUES (?, ?, ?, ?, ?)");
} catch (Exception $e) {
    $colonneCategorieOk = false;
    $stmtInsertPanne = $connexion->prepare("INSERT INTO pannes (id_equipement, date_panne, duree, type_panne) VALUES (?, ?, ?, ?)");
}

$cacheLignes = [];
$cacheEquipements = [];
$nbImportees = 0;
$nbIgnorees = 0;

try {
    $connexion->beginTransaction();

    for ($i = $ligneEnteteIdx + 1; $i < count($toutesLesLignes); $i++) {
        $ligne = $toutesLesLignes[$i];

        $nomLigne = isset($indexColonnes['ligne'], $ligne[$indexColonnes['ligne']]) ? trim($ligne[$indexColonnes['ligne']]) : '';
        $maintenance = isset($indexColonnes['maintenance'], $ligne[$indexColonnes['maintenance']]) ? trim($ligne[$indexColonnes['maintenance']]) : '';
        $dateBrute = isset($indexColonnes['date'], $ligne[$indexColonnes['date']]) ? trim($ligne[$indexColonnes['date']]) : '';
        $dureeBrute = isset($indexColonnes['duree'], $ligne[$indexColonnes['duree']]) ? trim($ligne[$indexColonnes['duree']]) : '';
        $equipement = isset($indexColonnes['equipement'], $ligne[$indexColonnes['equipement']]) ? trim($ligne[$indexColonnes['equipement']]) : '';
        $categorieArret = isset($indexColonnes['arrets'], $ligne[$indexColonnes['arrets']]) ? trim($ligne[$indexColonnes['arrets']]) : '';

        // Ignorer les lignes incomplètes
        if ($nomLigne === '' || $equipement === '' || $dateBrute === '') {
            $nbIgnorees++;
            continue;
        }

        // Conversion de la date (JJ/MM/AAAA, AAAA-MM-JJ, ou date sérielle Excel)
        $datePanne = null;
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $dateBrute, $m)) {
            $datePanne = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        } elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $dateBrute, $m)) {
            $datePanne = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        } elseif (is_numeric($dateBrute)) {
            $timestamp = (floatval($dateBrute) - 25569) * 86400;
            $datePanne = gmdate('Y-m-d', (int) $timestamp);
        }

        if ($datePanne === null) {
            $nbIgnorees++;
            continue;
        }

        $duree = floatval(str_replace(',', '.', $dureeBrute));

        // --- Ligne (lignes.nom_lignes = colonne "Ligne" du fichier, ex: LN, LS, AP1/2...) ---
        if (!isset($cacheLignes[$nomLigne])) {
            $stmtFindLigne->execute([$nomLigne]);
            $idLigne = $stmtFindLigne->fetchColumn();
            if (!$idLigne) {
                $stmtInsertLigne->execute([$nomLigne]);
                $idLigne = $connexion->lastInsertId();
            }
            $cacheLignes[$nomLigne] = $idLigne;
        }
        $idLigne = $cacheLignes[$nomLigne];

        // --- Equipement ---
        $cleEquip = $equipement . '||' . $idLigne;
        if (!isset($cacheEquipements[$cleEquip])) {
            $stmtFindEquip->execute([$equipement, $idLigne]);
            $idEquip = $stmtFindEquip->fetchColumn();
            if (!$idEquip) {
                $stmtInsertEquip->execute([$equipement, $idLigne]);
                $idEquip = $connexion->lastInsertId();
            }
            $cacheEquipements[$cleEquip] = $idEquip;
        }
        $idEquip = $cacheEquipements[$cleEquip];

        // --- Panne ---
        if ($colonneCategorieOk) {
            $stmtInsertPanne->execute([$idEquip, $datePanne, $duree, $maintenance, $categorieArret]);
        } else {
            $stmtInsertPanne->execute([$idEquip, $datePanne, $duree, $maintenance]);
        }
        $nbImportees++;
    }

    $connexion->commit();
} catch (Exception $e) {
    $connexion->rollBack();
    header("Location: dashboard.php?import_msg=erreur&detail=" . urlencode("Erreur pendant l'import : " . $e->getMessage()));
    exit();
}

header("Location: dashboard.php?import_msg=succes&nb=$nbImportees&ignorees=$nbIgnorees");
exit();