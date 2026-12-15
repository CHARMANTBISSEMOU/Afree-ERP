<?php
require 'db.php';
$produits = $pdo->query("SELECT * FROM produits")->fetchAll();
foreach ($produits as $p) {
    echo $p['id'] . ' - ' . $p['nom'] . ' - ' . $p['code_barre'] . ' - stock : ' . $p['stock'] . '<br>';
}