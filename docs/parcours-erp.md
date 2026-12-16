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
