<?php
require_once 'connexion.php';

if (isset($_POST['submit']) && isset($_FILES['excel_file'])) {
    
    $cheminTemporaire = $_FILES['excel_file']['tmp_name'];
    
    if (($handle = fopen($cheminTemporaire, "r")) !== FALSE) {
        
        $ligneActuelle = 0;
        $insertionsReussies = 0;
        $erreurs = 0;
        
        while (($data = fgetcsv($handle, 1000, ";")) !== FALSE) {
            $ligneActuelle++;
            
            // N'ignoriw les 14 premiers stour khawyin
            if ($ligneActuelle < 15) {
                continue; 
            }
            
            $atelier     = isset($data[3]) ? trim($data[3]) : '';
            $typePanne   = isset($data[4]) ? trim($data[4]) : '';
            $datePanne   = isset($data[7]) ? trim($data[7]) : '';
            $duree       = isset($data[8]) ? floatval(str_replace(',', '.', $data[8])) : 0;
            $motif       = isset($data[9]) ? trim($data[9]) : '';
            $equipement  = isset($data[10]) ? trim($data[10]) : '';
            
            if (empty($atelier) || empty($equipement)) {
                continue;
            }
            
            // Formatage dyal la date
            $dateExploded = explode('/', $datePanne);
            if (count($dateExploded) == 3) {
                $datePanneSQL = $dateExploded[2] . '-' . $dateExploded[1] . '-' . $dateExploded[0];
            } else {
                $datePanneSQL = '2016-01-01';
            }

            try {
                // 1. Ligne (CORRIGÉ : 'nom_lignes' b 's')
                $stmt = $connexion->prepare("SELECT id FROM lignes WHERE nom_lignes = ?");
                $stmt->execute([$atelier]);
                $ligneDb = $stmt->fetch();
                
                if (!$ligneDb) {
                    $insLigne = $connexion->prepare("INSERT INTO lignes (nom_lignes) VALUES (?)");
                    $insLigne->execute([$atelier]);
                    $idLigne = $connexion->lastInsertId();
                } else {
                    $idLigne = $ligneDb['id'];
                }
                
                // 2. Equipement
                $stmt = $connexion->prepare("SELECT id FROM equipements WHERE nom_equipement = ? AND id_ligne = ?");
                $stmt->execute([$equipement, $idLigne]);
                $equipDb = $stmt->fetch();
                
                if (!$equipDb) {
                    $insEquip = $connexion->prepare("INSERT INTO equipements (nom_equipement, id_ligne) VALUES (?, ?)");
                    $insEquip->execute([$equipement, $idLigne]);
                    $idEquipement = $connexion->lastInsertId();
                } else {
                    $idEquipement = $equipDb['id'];
                }
                
                // 3. Panne
                $insPanne = $connexion->prepare("INSERT INTO pannes (date_panne, id_equipement, type_panne, duree, motif) VALUES (?, ?, ?, ?, ?)");
                $insPanne->execute([$datePanneSQL, $idEquipement, $typePanne, $duree, $motif]);
                
                $insertionsReussies++;
                
            } catch (Exception $e) {
                $erreurs++;
                echo "<p style='color:red; text-align:center;'>Erreur Ligne $ligneActuelle : " . $e->getMessage() . "</p>";
            }
        }
        
        fclose($handle);
        
        // Affichage dyal naja7 l'3amaliya
        if ($insertionsReussies > 0) {
            echo "<div style='padding:40px; font-family:sans-serif; text-align:center; margin-top:50px;'>";
            echo "<h1 style='color:#198754; font-size: 30px;'>🎉 Importation réussie avec succès !</h1>";
            echo "<p style='font-size:20px;'>L'application a inséré <strong>$insertionsReussies</strong> lignes de pannes f la base de données.</p>";
            echo "<br>";
            echo "<a href='dashboard.php' style='display:inline-block; padding:15px 30px; background-color:#1b4d3e; color:white; text-decoration:none; border-radius:8px; font-weight:bold; font-size:18px;'>📊 Voir le Dashboard</a>";
            echo "</div>";
        } elseif ($erreurs == 0) {
            echo "<h3 style='text-align:center; color:orange;'>⚠️ Aucune donnée n'a été insérée. Vérifiez le fichier.</h3>";
        }
    }
} else {
    echo "Erreur d'accès.";
}
?>