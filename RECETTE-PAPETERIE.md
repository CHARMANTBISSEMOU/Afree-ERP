# Jeu fictif Papeterie du Centre

Utilisez une installation locale d’Afree-ERP et une base PostgreSQL **dédiée aux essais** dont le nom commence par `afree_` et se termine par `_demo`, `_recette` ou `_test`. Le port est celui de votre configuration locale. Ne pointez jamais vers une base de travail.

1. Appliquez les migrations sur cette base de test existante avec `php artisan migrate`. Créez l’espace fictif `recette-papeterie-centre` et son compte dédié avec `php artisan afree:initialiser recette-papeterie-centre qa-papeterie@example.invalid`. Cette commande vous demande de choisir un mot de passe local. Ne le versionnez pas.
2. Lancez `php artisan db:seed --class=PapeterieRecetteSeeder`. Vous pouvez relancer cette commande sans doublons ; elle ne remplace pas les fiches déjà saisies avec les mêmes clés.
3. Connectez-vous avec le compte de recette dans Edge. Activez Partenaires, Catalogue et CRM si nécessaire, puis attribuez au rôle de recette les droits métier appropriés via le socle. Vérifiez les fiches client et fournisseur, le prospect, le cahier, la ramette, le service de reliure et le tarif écoles (900 FCFA par cahier à partir de 10).

Quand les parcours métier correspondants seront livrés, testez un devis de 20 cahiers à 900 FCFA et 2 ramettes à 3 500 FCFA (25 000 FCFA avant taxes), puis le suivi d’un paiement fictif de 10 000 FCFA et d’un solde de 15 000 FCFA. Les modules non livrés ne sont pas simulés par le seeder.
