<?php
require 'db.php';
$id = (int)$_GET['id'];

$st = $pdo->prepare("SELECT statut FROM inventaire WHERE id = ?");
$st->execute([$id]);
$statut = $st->fetchColumn();

$st = $pdo->prepare("SELECT p.nom, p.code_barre, l.qte_theorique, l.qte_comptee,
                            (l.qte_comptee - l.qte_theorique) AS ecart
                     FROM inventaire_lignes l
                     JOIN produits p ON p.id = l.produit_id
                     WHERE l.inventaire_id = ?");
$st->execute([$id]);
$lignes = $st->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Comptage</title>
</head>
<body>
    <?php include 'menu.php'; ?>
  <a href="inventaires.php">← Retour</a>
  <h2>Inventaire n°<?= $id ?> (<?= $statut ?>)</h2>

  <?php if ($statut === 'EN_COURS'): ?>
    <input id="code" placeholder="Scanner ou taper un code-barre" autofocus size="35">
    <span id="msg"></span>
  <?php endif; ?>

  <br><br>
  <table border="1" cellpadding="6">
    <tr><th>Produit</th><th>Code</th><th>Théorique</th><th>Compté</th><th>Écart</th></tr>
    <?php foreach ($lignes as $l): ?>
    <tr>
      <td><?= htmlspecialchars($l['nom']) ?></td>
      <td><?= htmlspecialchars($l['code_barre']) ?></td>
      <td><?= $l['qte_theorique'] ?></td>
      <td><?= $l['qte_comptee'] ?></td>
      <td style="color:<?= $l['ecart'] == 0 ? 'green' : 'red' ?>"><?= $l['ecart'] ?></td>
    </tr>
    <?php endforeach; ?>
  </table>

  <?php if ($statut === 'EN_COURS'): ?>
  <br>
  <form method="post" action="valider.php"
        onsubmit="return confirm('Valider cet inventaire ? Le stock sera mis à jour.')">
    <input type="hidden" name="id" value="<?= $id ?>">
    <button>Valider l'inventaire</button>
  </form>
  <?php endif; ?>  

<?php if ($statut === 'EN_COURS'): ?>
<script>
const champ = document.getElementById('code');
champ.addEventListener('keydown', function (e) {
  if (e.key !== 'Enter') return;
  const d = new FormData();
  d.append('inventaire_id', <?= $id ?>);
  d.append('code', champ.value);
  fetch('api_scan.php', { method: 'POST', body: d })
    .then(r => r.json())
    .then(r => {
      if (r.ok) {
        location.reload();
      } else {
        document.getElementById('msg').textContent = r.msg;
        champ.value = '';
        champ.focus();
      }
    });
});
</script>
<?php endif; ?>
</body>
</html>