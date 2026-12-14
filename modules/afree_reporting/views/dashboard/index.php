<h1>Tableau de bord</h1>
<form method="get">Debut: <input type="date" name="debut"> Fin: <input type="date" name="fin"> Devise: <select name="devise"><option>XAF</option><option>EUR</option><option>USD</option></select><button>Filtrer</button></form>
<p>Derniere mise a jour: <?= $kpis['derniere_mise_a_jour'] ?? 'Donnees indisponibles' ?></p>
<div>Facture: <?= KpiCalculator::afficher($kpis['facture'] ?? null) ?> <?= $kpis['devise'] ?></div>
<div>Encaisse: <?= KpiCalculator::afficher($kpis['encaisse'] ?? null) ?> <?= $kpis['devise'] ?></div>
<div>Reste a payer: <?= KpiCalculator::afficher($kpis['reste_a_payer'] ?? null) ?> <?= $kpis['devise'] ?></div>
<div>Commandes: <?= KpiCalculator::afficher($kpis['commandes'] ?? null) ?></div>
<div>Stock bas: <?= KpiCalculator::afficher($kpis['stock_bas'] ?? null) ?></div>
<?php if (($kpis['facture'] ?? 0) == 0 && ($kpis['commandes'] ?? 0) == 0): ?><p>Aucune donnee pour cette periode - Etat zero</p><?php endif; ?>
