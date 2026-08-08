<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OCP TRG - Suivi des Pertes</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .navbar-ocp { background-color: #1b4d3e; } /* Couleur verte OCP */
    </style>
</head>
<body>

    <nav class="navbar navbar-ocp navbar-dark shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold" href="#">📊 OCP - Suivi des Pertes en TRG</a>
        </div>
    </nav>

    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                
                <div class="card shadow-sm border-0 rounded-3">
                    <div class="card-header bg-white py-3">
                        <h4 class="card-title mb-0 text-success fw-bold">📥 Importation des données Excel (Arrêts)</h4>
                    </div>
                    <div class="card-body p-4">
                        <p class="text-muted">Sélectionnez le fichier Excel ou CSV des pannes de maintenance pour alimenter le tableau de bord.</p>
                        
                        <form action="upload.php" method="POST" enctype="multipart/form-data" class="mt-4">
                            <div class="mb-3">
                                <label for="fileExcel" class="form-label fw-semibold">Choisir un fichier :</label>
                                <input class="form-control" type="file" id="fileExcel" name="excel_file" accept=".csv, .xlsx, .xls" required>
                            </div>
                            <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-4">
                                <button type="submit" name="submit" class="btn btn-success px-4 py-2 fw-bold shadow-sm">🚀 Lancer l'importation</button>
                            </div>
                        </form>

                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>