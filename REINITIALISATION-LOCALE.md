# Réinitialisation d’une installation locale

Dans **Paramètres du profil → Administration de l’organisation**, le bouton **Réinitialiser l’application** revient au premier démarrage. Il supprime les données PostgreSQL de cette installation, sans archive, en conservant la structure des tables et l’historique des migrations.

L’activation est explicite pour chaque installation. Dans son fichier de configuration locale, renseigner :

- `AFREE_FACTORY_RESET_ENABLED=true`
- `AFREE_FACTORY_RESET_DATABASE` avec le nom exact de sa base PostgreSQL
- `AFREE_FACTORY_RESET_SCHEMA` avec le nom exact de son schéma PostgreSQL dédié (le chemin de recherche ne doit contenir que ce schéma)

Ne jamais activer sur un schéma partagé avec d’autres applications ou organisations. Le compte doit être administrateur et la connexion HTTP et PostgreSQL doit rester locale. Par défaut, le bouton n’est pas disponible. En cas de contrainte provenant d’un autre schéma, l’effacement entier est refusé. Cette opération ne supprime pas les fichiers non stockés dans la base.

## Test PostgreSQL

La suite doit tourner sur une base jetable dédiée dont le nom commence par `afree_m03_test_` : `RefreshDatabase` reconstruit son schéma. Le scénario `tests/Feature/ResetLocalRecipeTest.php` configure le schéma cible, ajoute un marqueur dans un autre schéma, effectue la réinitialisation confirmée puis vérifie que le marqueur et l’historique des migrations restent présents, que les tables de l’installation sont vidées et que le premier démarrage peut créer une nouvelle organisation.

```sh
php artisan test tests/Feature/ResetLocalRecipeTest.php
```
