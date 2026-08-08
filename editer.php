<?php
require_once 'connexion.php';

// 1. Njibo les informations dyal la panne
if (isset($_GET['id'])) {
    $id = $_GET['id'];
    
    $stmt = $connexion->prepare("
        SELECT p.*, e.nom_equipement, l.nom_lignes 
        FROM pannes p 
        JOIN equipements e ON p.id_equipement = e.id 
        JOIN lignes l ON e.id_ligne = l.id 
        WHERE p.id = ?
    ");
    $stmt->execute([$id]);
    $panne = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$panne) {
        die("Panne introuvable !");
    }
} else {
    header("Location: gestion.php");
    exit();
}

// 2. Mlli l'utilisateur y'cliki 3la Enregistrer
if (isset($_POST['submit'])) {
    $date_panne = $_POST['date_panne'];
    $type_panne = $_POST['type_panne'];
    $duree = floatval($_POST['duree']);
    $motif = $_POST['motif'];
    
    $updateStmt = $connexion->prepare("UPDATE pannes SET date_panne = ?, type_panne = ?, duree = ?, motif = ? WHERE id = ?");
    $updateStmt->execute([$date_panne, $type_panne, $duree, $motif, $id]);
    
    header("Location: gestion.php?msg=updated");
    exit();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Modifier une Panne - OCP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root { --ocp-dark-green: #00594C; --ocp-light-green: #7AB800; --ocp-bg-color: #F4F7F6; }
        body { background-color: var(--ocp-bg-color); font-family: 'Segoe UI', Tahoma, sans-serif; }
        .navbar-ocp { background-color: var(--ocp-dark-green); border-bottom: 4px solid var(--ocp-light-green); }
        .card-edit { border: none; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.08); }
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
        <div class="card card-edit p-4 bg-white">
            <h3 class="fw-bold mb-4 text-center" style="color: var(--ocp-dark-green);">✏️ Modifier la Panne</h3>
            
            <form method="POST" action="">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-muted">Ligne</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($panne['nom_lignes']) ?>" disabled>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-muted">Équipement</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($panne['nom_equipement']) ?>" disabled>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Date de la panne</label>
                    <input type="date" name="date_panne" class="form-control" value="<?= $panne['date_panne'] ?>" required>
                </div>

                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Type de panne</label>
                        <input type="text" name="type_panne" class="form-control" value="<?= htmlspecialchars($panne['type_panne']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Durée (Heures)</label>
                        <input type="number" step="0.01" name="duree" class="form-control" value="<?= $panne['duree'] ?>" required>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-bold">Motif de l'arrêt</label>
                    <textarea name="motif" class="form-control" rows="3" required><?= htmlspecialchars($panne['motif']) ?></textarea>
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" name="submit" class="btn btn-ocp fw-bold py-2">💾 Enregistrer les modifications</button>
                    <a href="gestion.php" class="btn btn-light fw-bold">Annuler</a>
                </div>
            </form>
        </div>
    </div>

</body>
</html>