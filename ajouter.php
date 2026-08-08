<?php
require_once 'connexion.php';

// 1. Njibo les équipements bach n3mro bihom l'menu déroulant (Select)
try {
    $stmtEq = $connexion->query("
        SELECT e.id, e.nom_equipement, l.nom_lignes 
        FROM equipements e 
        JOIN lignes l ON e.id_ligne = l.id 
        ORDER BY l.nom_lignes, e.nom_equipement
    ");
    $equipements = $stmtEq->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    die("Erreur : " . $e->getMessage());
}

// 2. Mlli l'utilisateur y'cliki 3la Ajouter
if (isset($_POST['submit'])) {
    $date_panne = $_POST['date_panne'];
    $id_equipement = $_POST['id_equipement'];
    $type_panne = $_POST['type_panne'];
    $duree = floatval($_POST['duree']);
    $motif = $_POST['motif'];
    
    try {
        $ins = $connexion->prepare("INSERT INTO pannes (date_panne, id_equipement, type_panne, duree, motif) VALUES (?, ?, ?, ?, ?)");
        $ins->execute([$date_panne, $id_equipement, $type_panne, $duree, $motif]);
        
        // Nrej3o l'gestion.php m3a message dyal naja7
        header("Location: gestion.php?msg=added");
        exit();
    } catch (Exception $e) {
        $erreur = "Erreur lors de l'ajout : " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Ajouter une Panne - OCP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root { --ocp-dark-green: #00594C; --ocp-light-green: #7AB800; --ocp-bg-color: #F4F7F6; }
        body { background-color: var(--ocp-bg-color); font-family: 'Segoe UI', Tahoma, sans-serif; }
        .navbar-ocp { background-color: var(--ocp-dark-green); border-bottom: 4px solid var(--ocp-light-green); }
        .card-add { border: none; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.08); }
        .btn-ocp { background-color: var(--ocp-dark-green); color: #fff; }
        .btn-ocp:hover { background-color: #004036; color: #fff; }
    </style>
</head>
<body>

    <nav class="navbar navbar-ocp navbar-dark shadow-sm py-3 mb-5">
        <div class="container">
            <a class="navbar-brand fw-bold" href="gestion.php">⬅ Retour à la gestion</a>
        </div>
    </nav>

    <div class="container" style="max-width: 700px;">
        
        <?php if(isset($erreur)): ?>
            <div class="alert alert-danger fw-bold"><?= $erreur ?></div>
        <?php endif; ?>

        <div class="card card-add p-4 bg-white">
            <h3 class="fw-bold mb-4 text-center" style="color: var(--ocp-dark-green);">➕ Saisir une nouvelle panne</h3>
            
            <form method="POST" action="">
                
                <div class="mb-3">
                    <label class="form-label fw-bold">Équipement concerné</label>
                    <select name="id_equipement" class="form-select" required>
                        <option value="">-- Sélectionnez l'équipement --</option>
                        <?php foreach($equipements as $eq): ?>
                            <option value="<?= $eq['id'] ?>">
                                <?= htmlspecialchars($eq['nom_lignes']) ?> ➔ <?= htmlspecialchars($eq['nom_equipement']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Date de la panne</label>
                        <input type="date" name="date_panne" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Type de panne</label>
                        <select name="type_panne" class="form-select" required>
                            <option value="">-- Choisir --</option>
                            <option value="MECANIQUE">Mécanique</option>
                            <option value="ELECTRIQUE">Électrique</option>
                            <option value="INSTRUMENTATION">Instrumentation</option>
                            <option value="EXPLOITATION">Exploitation</option>
                            <option value="AUTRE">Autre</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Durée de l'arrêt (en Heures)</label>
                    <input type="number" step="0.01" name="duree" class="form-control" placeholder="Ex: 1.5 pour 1h30" required>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-bold">Motif de l'arrêt</label>
                    <textarea name="motif" class="form-control" rows="3" placeholder="Décrivez brièvement le problème..." required></textarea>
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" name="submit" class="btn btn-ocp fw-bold py-2">💾 Ajouter la panne</button>
                    <a href="gestion.php" class="btn btn-light fw-bold">Annuler</a>
                </div>
            </form>
        </div>
    </div>

</body>
</html>