# Checklist d'intégration M2-C

À remplir avec le groupe 1 avant C6. Les cases restent ouvertes tant que le contrôle n'a pas été fait sur un clone propre.

## Écrans et navigation

- [ ] C1 : valider les maquettes de l'annuaire et les filtres avec le groupe 1.
- [ ] C2 : vérifier les routes Clients/Fournisseurs réelles à la place de l'aperçu.
- [ ] C3 : vérifier recherche, statut, catégorie (quand B4 est disponible), tri, pagination et affichage mobile/clavier.
- [ ] C4 : vérifier les liens Clients/Fournisseurs, Ajouter un client et les liens depuis Organisation après activation du module.
- [ ] K04 et K15 : noter la confirmation du groupe 1 pour les adresses, les menus et les liens d'Organisation.

## API et sécurité

- [ ] C5 : valider les deux routes GET et paramètres avec le groupe 1 et M2-E.
- [ ] K06 : remplacer le repli de session si le socle fournit une authentification API différente.
- [ ] Vérifier 401, 403, 404, 422 et 429, ainsi que la réponse Problem Details.
- [ ] Vérifier séparation des permissions client/fournisseur et isolation par organisation.
- [ ] Confirmer que le tri accepte uniquement les colonnes publiées et `per_page` ne dépasse pas 100.
- [ ] M2-E reporte l'API dans `openapi.yaml`.

## Recette

- [ ] Suite du module verte sur SQLite et PostgreSQL.
- [ ] Installation du module, activation/désactivation/réactivation testées sur une base neuve.
- [ ] Liens de navigation validés dans le parcours de démonstration.
