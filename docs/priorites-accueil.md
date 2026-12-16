# Priorités de l’accueil

**Utilité.** Après les raccourcis, « À traiter maintenant » regroupe trois situations qui appellent une action. Il n’apparaît pas si aucun rappel n’est applicable. Il ne remplace ni le tableau de bord ni les notifications des modules.

| Priorité | Elle apparaît si… | Destination |
| --- | --- | --- |
| Factures échues | Au moins une facture émise doit encore être réglée et son échéance est passée. Les paiements et avoirs émis sont pris en compte. | Impayés, filtre « En retard » |
| Commandes à réceptionner | Une commande ouverte ou partiellement reçue comporte encore une quantité à recevoir. Une date prévue future n’exclut pas une commande déjà réceptionnable. | Réceptions fournisseurs |
| Alertes de stock non lues | Une notification Stocks n’a pas été marquée comme vue. Cela ne signifie pas forcément que l’article est toujours en dessous du seuil. | Alertes de stock |

**Faisabilité et coût.** Pas de migration ni de service externe. Chaque module fournit au socle une lecture optionnelle, filtrée par l’entreprise et par les droits effectifs. Il vérifie seulement si une situation existe ; l’accueil n’affiche ni compteur approximatif ni données détaillées d’un client ou d’un fournisseur. L’ordre est fixe (encaissement, réceptions, stocks), pas un classement calculé de l’urgence.

**Recette.** Sur une base de test, ouvrez une commande fournisseur puis revenez à l’accueil. Vérifiez la présence de sa priorité après une réception partielle, puis sa disparition à la réception finale. Vérifiez qu’une facture échue amène à la liste filtrée, et qu’après règlement la priorité se retire s’il n’y a pas d’autre facture échue. Marquez une alerte comme vue, puis contrôlez le résultat à l’accueil. Avec des droits insuffisants ou une autre entreprise, les cartes correspondantes ne doivent pas apparaître.

Tests serveur : `php artisan test --filter=WorkspacePrioritiesTest`.
