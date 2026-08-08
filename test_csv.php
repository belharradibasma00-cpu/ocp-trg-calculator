<!DOCTYPE html>
<html>
<head><title>Scanner CSV</title></head>
<body style="padding: 20px; font-family: sans-serif;">
    <h3>🔍 Scanner le fichier CSV</h3>
    <form method="POST" enctype="multipart/form-data">
        <input type="file" name="excel_file" accept=".csv" required>
        <button type="submit" style="padding: 5px 15px; background: #198754; color: white; border: none;">Scanner</button>
    </form>
    <hr>
    <?php
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] == 0) {
        // Njarbo b point-virgule
        $handle = fopen($_FILES['excel_file']['tmp_name'], "r");
        $row = 1;
        echo "<h4>Résultat des 15 premières lignes :</h4>";
        while (($data = fgetcsv($handle, 1000, ";")) !== FALSE && $row <= 15) {
            echo "<b>Ligne $row :</b><br><pre>";
            print_r($data);
            echo "</pre><hr>";
            $row++;
        }
        fclose($handle);
    }
    ?>
</body>
</html>