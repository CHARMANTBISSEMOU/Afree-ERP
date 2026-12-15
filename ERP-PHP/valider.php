<?php
require 'db.php';

$id = (int)$_POST['id'];

$pdo->beginTransaction();
try {
    $st = $pdo->prepare("SELECT statut FROM inventaire WHERE id = ? FOR UPDATE");
    $st->execute([$id]);
    if ($st->fetchColumn() !== 'EN_COURS') {
        throw new Exception('Inventaire déjà validé');
    }

    $pdo->prepare("UPDATE produits p
                   JOIN inventaire_lignes l ON l.produit_id = p.id
                   SET p.stock = l.qte_comptee
                   WHERE l.inventaire_id = ?")
        ->execute([$id]);

    $pdo->prepare("UPDATE inventaire
                   SET statut = 'VALIDE', date_validation = NOW()
                   WHERE id = ?")
        ->execute([$id]);

    $pdo->commit();
} catch (Exception $e) {
    $pdo->rollBack();
    die($e->getMessage());
}

header('Location: inventaires.php');
exit;