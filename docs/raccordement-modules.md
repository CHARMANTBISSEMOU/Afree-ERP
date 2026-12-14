# Charger un module métier depuis le dépôt

Le socle enregistre les providers Laravel des modules déjà intégrés au dépôt. « Télécharger les extensions » ne récupère pas de PHP depuis Internet. Seul le code relu et livré avec le projet est utilisé.

1. Le groupe livre `modules/<id>/module.json` (voir le schéma), son `composer.json`, son provider et ses migrations. Le même provider doit être déclaré dans les deux fichiers ; son namespace Afree est déclaré dans `autoload.psr-4`. Une dépendance obligatoire à un autre module métier doit aussi être présente dans le dépôt.
2. Après mise à jour du dépôt, exécuter `php artisan migrate` avant de proposer l’activation. La base est partagée : les tables sont préparées une fois par déploiement, pas recréées pour chaque entreprise.
3. Les routes métier doivent vérifier côté serveur l’organisation active, l’état de l’extension et les droits de l’utilisateur. Le chargement du provider ne donne aucun droit à un utilisateur. Le catalogue actuel conserve ses cartes d’aperçu ; une carte existante peut ouvrir les vraies routes du module portant le même identifiant.
4. Ce raccordement ne remplace ni les contrats entre modules, ni la validation du cycle complet en recette. Les cartes et onglets déclarés par de nouveaux modules hors du catalogue actuel demandent encore leur intégration au socle.

## Exécuter les tests du dépôt

La configuration PHPUnit charge les providers et les espaces de noms de test déclarés par les manifestes, puis inclut automatiquement les tests du socle et de tous les modules :

```powershell
php artisan test
```

Les tests locaux utilisent SQLite en mémoire. Pour PostgreSQL, configurez `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD` vers une base de test vide et dédiée avant de lancer la même commande. Les deux configurations s’exécutent dans GitHub Actions.
