# Recette ergonomique Afree-ERP : tester les deux lots ensemble

Utilisez une entreprise de test. Les réceptions, livraisons, factures et paiements sont réels dans l'entreprise active. La mise à jour de l'interface ne crée aucune donnée et ne nécessite aucune migration.

## Faire un seul parcours complet

1. **Accueil → Ajouter un produit.** Suivez [le parcours du premier produit](recette-premier-produit.md) si besoin. Pour ce scénario, créez par exemple « Riz Dorf Super », unité Sac, prix de vente HT **5 000 XAF**, sans taxe. Vous pouvez laisser le stock initial à zéro et le constituer dans l'étape suivante.
2. **Achats → Commandes fournisseurs.** Créez un brouillon de **12 sacs** à partir d'un fournisseur actif. Suivez **Suite de la commande** pour le soumettre. Si des approbations sont configurées, faites intervenir les personnes habilitées. L'accueil propose **Ouvrir les réceptions** tant que la commande ouverte comporte un reliquat. Réceptionnez **8**, puis **4**. Vérifiez que les deux mouvements sont consultables et que la commande terminée ne propose plus de réception.
3. **Accueil → Créer un devis.** Prenez un client actif et **10 sacs**. Après avoir transmis l'offre par votre canal habituel, marquez-la comme envoyée, acceptez-la, créez la commande et validez-la. Retournez au devis : il doit ouvrir la commande existante plutôt que proposer d'en recréer une. Préparez le bon et livrez **10 sacs**. Dans le stock, il reste **2** si le stock avant les achats était nul.
4. **Bon de livraison → Ouvrir le brouillon de facture.** Vérifiez le montant **50 000 XAF**, émettez la facture, puis enregistrez **20 000 XAF**. La fiche doit afficher **30 000 XAF** restant à payer. Enregistrez le solde ; la fiche ne propose plus de paiement pour cette facture.
5. **Accueil → À traiter maintenant.** Une facture passée à échéance avec un solde ou une alerte stock non lue fait apparaître son raccourci réel. Un membre sans le droit correspondant ne doit pas le voir. Il n'est pas nécessaire de modifier l'horloge ou la base Recette pour faire apparaître ces cas : les tests HTTP ci-dessous les couvrent. Si aucune priorité n'est applicable, la rubrique est masquée.

## Choix, coût et limites

- Les priorités signalent trois faits vérifiables : échéances dépassées, quantités fournisseurs en attente et alertes Stocks non lues. Elles ne sont ni prédictives ni une affirmation générale qu'une entreprise n'a aucun travail en attente.
- L'action est présentée sur le document existant, avec son contexte, son solde ou son reliquat ; aucun écran de saisie parallèle. Le carrousel demeure secondaire.
- Le bénéfice attendu est moins de recherche et de retours en arrière, pas un gain de temps chronométré. Les contrôles restent côté serveur et l'affichage de l'accueil ne déclenche aucune écriture métier.

## Tests livrés

- `tests/Feature/WorkspacePrioritiesTest.php` : apparition, droits, isolement et disparition après traitement.
- `modules/afree_sales/tests/Feature/QuoteToInvoiceFlowTest.php` : liens du devis à la commande, bons partiels puis complets, lecture seule et facture.
- Suite HTTP Achats et Facturation : soumission, approbations, réception, émission, paiements et droits.
- `tests/browser/workflow-guidance.cjs` : scénario de réception et de vente complète dans Chromium. Sur un serveur web local démarré sur une base de test neuve : `ERP_URL`, `ERP_DISPOSABLE_DB=1`, `ERP_CHECK_PRIORITIES=1` ; ajouter `ERP_MOBILE=1` pour une largeur de 412 px. Ne pas utiliser la base Recette habituelle pour ce script.
