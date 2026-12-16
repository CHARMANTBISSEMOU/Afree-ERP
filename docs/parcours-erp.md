# Parcours de travail Afree-ERP

L’accueil relie les écrans de travail existants. Les parcours n’affichent que les écrans actifs et autorisés pour l’organisation courante. Les chiffres d’exemple ne sont plus affichés sur l’accueil : pour les chiffres réels, ouvrir le tableau de bord de Pilotage.

| Parcours | Étapes à vérifier | Résultat attendu |
| --- | --- | --- |
| Organisation | Ouvrir la fiche, installer les extensions nécessaires, attribuer les droits | Chaque compte ouvre seulement les écrans autorisés pour son organisation. |
| Achats et Stocks | Choisir un fournisseur et un produit existants, approuver la commande, réceptionner en deux fois | Le stock augmente de la quantité reçue à chaque réception. Rejouer une réception ne crée pas une deuxième entrée. |
| CRM et Partenaires | Enregistrer un prospect, le convertir, suivre le lien vers la fiche | Un même prospect ne crée pas deux clients. Le lien respecte les droits Partenaires. |
| Ventes et Facturation | Créer un devis, le convertir en commande, réserver, livrer partiellement, émettre, puis payer en deux fois | La disponibilité tient compte de la réservation. La facture correspond à la livraison. Après le dernier paiement, le solde est nul. |
| Ressources humaines | Ouvrir le dossier RH du compte lié et passer aux congés | Aucun dossier d’un autre compte ou d’une autre organisation n’est exposé. |
| Pilotage | Ouvrir le tableau de bord et les rapports après ces opérations | Les indicateurs proviennent des modules actifs. Une donnée indisponible n’est pas remplacée par zéro. |

Les tests doivent utiliser une base de recette isolée. Ils n’activent aucune notification réelle.

## Simulation continue : Dorf Super

Le test `tests/Feature/DorfSuperBusinessJourneyTest.php` part d'une installation vide. Il configure l'organisation, installe les extensions et utilise les vrais formulaires ou API. Il n'insère ni partenaires, ni stock, ni ventes fictives directement dans les tables.

| Opération | Résultat observé |
| --- | --- |
| Organisation, catalogue et achats | Dorf Super, fournisseur, dépôt et article « Sac de riz 5 kg » sont créés. Les réceptions de 60 puis 40 sacs forment deux entrées, visibles aussi dans Pilotage. Les mêmes réceptions rejouées n'ajoutent rien. |
| CRM et partenaires | Le prospect « Résidence Les Palmiers » devient un seul client. Sa fiche permet de démarrer un devis avec le client présélectionné. |
| Ventes et stock | La commande de 15 laisse 100 sacs physiques, 15 réservés et 85 disponibles. Deux livraisons de 10 et 5 laissent successivement 90/5 puis 85/0 (physique/réservé). |
| Ventes et facturation | Aucune facture au devis ni à la réservation. Chaque bon de livraison crée un seul brouillon, de 50 000 puis 25 000 FCFA, accessible sur le bon si le lecteur a les droits Facturation. Le numéro définitif et le PDF viennent après émission volontaire. |
| Paiements et avoirs | Deux paiements de 20 000 et 30 000 FCFA soldent la première facture, sans doublon au rejeu. L'avoir de 5 000 réduit la seconde à 20 000 FCFA sans la modifier. Pilotage affiche 75 000 FCFA facturés, 50 000 encaissés et 20 000 restant dus. |
| RH (scénario séparé) | Dossier créé et lié à un membre de l'organisation par API ; le membre retrouve son dossier, ses congés et son pointage personnel. L'arrivée et le départ passent par les opérations existantes. Les accès hors organisation et en lecture seule sont vérifiés. |

Les tests ciblés couvrent aussi le stock insuffisant sans réservation partielle, la réception refusée sans mouvement, et l'absence de données dans Pilotage si une source est inactive. La correction de Pilotage s'applique aux nouveaux mouvements ; aucun historique n'est recalculé. La liaison du personnel n'a pas encore de formulaire dans cette version ; l'inventaire physique et le parcours visuel complet dans Edge ne sont pas validés ici. Aucun courriel ou message Telegram réel n'est envoyé.

Activer Facturation avant d'enregistrer la première livraison à facturer : dans cette version, l'activation du module ne recrée pas automatiquement les brouillons des livraisons déjà enregistrées.

## Raccourcis et inventaire dans le travail quotidien

- **Partenaires → Fiche → Historique commercial** : nombre total de documents accessibles et les dix plus récents, avec référence, date, état, total TTC et lien vers le document. Côté client, commandes et factures ; côté fournisseur, commandes d’achat. Les compteurs incluent les brouillons et annulations et ne représentent pas un total payé. « Aucune opération » n’est pas utilisé lorsqu’un module ou un droit manque.
- **Achats → Nouvelle commande** : créer un fournisseur ou un article stockable depuis le formulaire. L’enregistrement se fait dans Partenaires ou Catalogue, puis la fiche est sélectionnée sans recharger la commande. Le prix négocié reste propre à l’achat. Si l’unité manque, un utilisateur autorisé ouvre ses paramètres dans un autre onglet et actualise la liste dans la fenêtre de saisie.
- **Ventes → Devis** : rechercher un client ou le créer depuis le devis. La page ne se recharge pas ; quantités, prix et notes déjà saisis restent en place. Les actions de création exigent le droit du module concerné.
- **Catalogue ↔ Stocks** : ouvrir les stocks filtrés depuis la fiche d’un article stockable, puis revenir à sa fiche depuis la ligne de stock. Les liens ne donnent pas de droits supplémentaires.
- **Stocks → Inventaires et écarts** : ouvrir un brouillon pour un entrepôt, saisir les quantités physiques comptées pour les articles contrôlés, puis **Valider et ajuster le stock**. Un écart négatif exige un motif par ligne (perte, casse, vol, etc.). Une validation modifie le stock physique, conserve les réservations et génère un mouvement lié à l’inventaire avec le motif. Si le stock a changé depuis le comptage, l’article doit être recompté avant validation. La validation est atomique, et la relancer ne crée aucun deuxième mouvement.

Dans le scénario Dorf Super, un comptage de 83 sacs après les 85 calculés enregistre une perte de deux sacs et transmet le mouvement à Pilotage. Ce parcours remplace le point « inventaire physique non validé » de la simulation précédente.
