<?php
$serveur = "localhost";
$utilisateur = "root";
$mot_de_passe = ""; // Khawi f XAMPP
$base_de_donnees = "ocp_trg_db"; // Smiya dial la base

try {
    // Hna s-serr: bdelna charset=utf8 b charset=utf8mb4
    $connexion = new PDO("mysql:host=$serveur;dbname=$base_de_donnees;charset=utf8mb4", $utilisateur, $mot_de_passe);
    $connexion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("🔴 Erreur de connexion : " . $e->getMessage());
}
?>