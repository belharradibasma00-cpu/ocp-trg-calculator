<?php
session_start();

// Si l'utilisateur est déjà connecté, on le redirige vers le dashboard
if (isset($_SESSION['connecte']) && $_SESSION['connecte'] === true) {
    header("Location: dashboard.php");
    exit();
}

// Paramètres de connexion (Hardcoded pour la présentation)
$valid_user = "admin";
$valid_pass = "ocp2024";

if (isset($_POST['submit'])) {
    $username = $_POST['username'];
    $password = $_POST['password'];

    if ($username === $valid_user && $password === $valid_pass) {
        $_SESSION['connecte'] = true;
        header("Location: dashboard.php");
        exit();
    } else {
        $erreur = "Nom d'utilisateur ou mot de passe incorrect !";
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>OCP TRG - Connexion</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { 
            background-color: #F4F7F6; 
            font-family: 'Segoe UI', Tahoma, sans-serif; 
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-card { 
            border: none; 
            border-radius: 15px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.1); 
            width: 100%;
            max-width: 400px;
            overflow: hidden;
        }
        .login-header {
            background-color: #00594C; /* Vert foncé OCP */
            color: white;
            padding: 30px 20px;
            text-align: center;
            border-bottom: 5px solid #7AB800; /* Vert clair OCP */
        }
        .btn-ocp { 
            background-color: #00594C; 
            color: #fff; 
            padding: 10px;
            font-size: 1.1rem;
            transition: 0.3s;
        }
        .btn-ocp:hover { background-color: #004036; color: #fff; transform: translateY(-2px); }
    </style>
</head>
<body>

    <div class="login-card bg-white">
        <div class="login-header">
            <h2 class="fw-bold mb-0">OCP Group</h2>
            <p class="mb-0 mt-1" style="color: #d1e8e2;">Système d'Analyse TRG</p>
        </div>
        
        <div class="p-4">
            <h5 class="text-center fw-bold mb-4" style="color: #333;">🔒 Espace Administrateur</h5>
            
            <?php if(isset($erreur)): ?>
                <div class="alert alert-danger py-2 text-center fw-bold small"><?= $erreur ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-3">
                    <label class="form-label fw-bold text-muted small">Nom d'utilisateur</label>
                    <input type="text" name="username" class="form-control" placeholder="Entrez 'admin'" required>
                </div>
                <div class="mb-4">
                    <label class="form-label fw-bold text-muted small">Mot de passe</label>
                    <input type="password" name="password" class="form-control" placeholder="Entrez 'ocp2024'" required>
                </div>
                <button type="submit" name="submit" class="btn btn-ocp w-100 fw-bold rounded-3">Se connecter</button>
            </form>
        </div>
    </div>

</body>
</html>