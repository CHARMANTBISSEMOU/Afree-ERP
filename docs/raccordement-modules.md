# Charger un module métier depuis le dépôt

Le socle enregistre les providers Laravel des modules déjà intégrés au dépôt. « Télécharger les extensions » ne récupère pas de PHP depuis Internet. Seul le code relu et livré avec le projet est utilisé.

1. Le groupe livre `modules/<id>/module.json` (voir le schéma), son `composer.json`, son provider et ses migrations. Le même provider doit être déclaré dans les deux fichiers ; son namespace Afree est déclaré dans `autoload.psr-4`. Une dépendance obligatoire à un autre module métier doit aussi être présente dans le dépôt.
2. Après mise à jour du dépôt, exécuter `php artisan migrate` avant de proposer l’activation. La base est partagée : les tables sont préparées une fois par déploiement, pas recréées pour chaque entreprise.
3. Les routes métier doivent vérifier côté serveur l’organisation active, l’état de l’extension et les droits de l’utilisateur. Le chargement du provider ne donne aucun droit à un utilisateur. Le catalogue actuel conserve ses cartes d’aperçu ; une carte existante peut ouvrir les vraies routes du module portant le même identifiant.
4. Ce raccordement ne remplace ni les contrats entre modules, ni la validation du cycle complet en recette. Les cartes et onglets déclarés par de nouveaux modules hors du catalogue actuel demandent encore leur intégration au socle.

## Essai local du premier lot Partenaires

Tant que le groupe 2 n’a pas livré son manifeste, définir `AFREE_ENABLE_PARTNERS_PILOT=true` dans le `.env` **local**, avec `APP_ENV=local`. L’option est désactivée par défaut et ignorée en production. Aucun changement du `composer.json` principal ni de `bootstrap/providers.php` n’est nécessaire. Appliquer les migrations, puis activer Partenaires et ouvrir **Ajouter un client**. Les listes et onglets encore non livrés restent des aperçus.

Pour exécuter les tests du groupe 2, exporter `APP_ENV=testing`, `APP_LOCALE=fr` et `AFREE_ENABLE_PARTNERS_PILOT=true` dans le terminal de test et lancer `php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_partners/tests`.
