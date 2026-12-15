<?php
require 'db.php';
header('Content-Type: application/json');

$inv  = (int)$_POST['inventaire_id'];
$code = trim($_POST['code']);

$st = $pdo->prepare("SELECT statut FROM inventaire WHERE id = ?");
$st->execute([$inv]);
if ($st->fetchColumn() !== 'EN_COURS') {
    echo json_encode(['ok' => false, 'msg' => 'Inventaire fermé']);
    exit;
}

$st = $pdo->prepare("SELECT id, nom FROM produits WHERE code_barre = ?");
$st->execute([$code]);
$p = $st->fetch();
if (!$p) {
    echo json_encode(['ok' => false, 'msg' => 'Code inconnu']);
    exit;
}

$pdo->prepare("UPDATE inventaire_lignes SET qte_comptee = qte_comptee + 1
               WHERE inventaire_id = ? AND produit_id = ?")
    ->execute([$inv, $p['id']]);

echo json_encode(['ok' => true, 'msg' => $p['nom'] . ' +1']);