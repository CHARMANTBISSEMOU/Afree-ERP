<?php
require 'db.php';

if (isset($_POST['nouveau'])) {
    $pdo->beginTransaction();
    $pdo->exec("INSERT INTO inventaire () VALUES ()");
    $id = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO inventaire_lignes (inventaire_id, produit_id, qte_theorique)
                SELECT $id, id, stock FROM produits");
    $pdo->commit();
    header("Location: comptage.php?id=$id");
    exit;
}

$liste = $pdo->query("SELECT * FROM inventaire ORDER BY id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Inventaires</title>
</head>
<body>
    <?php include 'menu.php'; ?>
  <h2>Inventaires</h2>
  <form method="post">
    <button name="nouveau">Nouvel inventaire</button>
  </form>
  <br>
  <table border="1" cellpadding="6">
    <tr><th>N°</th><th>Date</th><th>Statut</th><th>Action</th></tr>
    <?php foreach ($liste as $i): ?>
    <tr>
      <td><?= $i['id'] ?></td>
      <td><?= $i['date_creation'] ?></td>
      <td><?= $i['statut'] ?></td>
      <td><a href="comptage.php?id=<?= $i['id'] ?>">Ouvrir</a></td>
    </tr>
    <?php endforeach; ?>
  </table>
</body>
</html>