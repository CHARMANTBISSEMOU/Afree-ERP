# Recette finale du groupe 1

Ce document décrit la recette du socle et du module Organisation, hors validation de leur interface graphique. Il sert à consigner des résultats reproductibles ; une commande documentée mais non exécutée ne vaut pas preuve de réussite.

## Périmètre disponible dans le dépôt

Les modules réels présents sont le socle `packages/afree-base`, Organisation `modules/afree_org`, Partenaires `modules/afree_partners`, Catalogue `modules/afree_catalog`, CRM `modules/afree_crm` et RH `modules/afree_hr`. Les cartes dans `packages/afree-base/demo-catalog` sont des aperçus et ne remplacent pas les modules métier réels.

Stocks, Ventes, Achats et Pilotage ne sont pas présents dans ce dépôt. Facturation (`modules/afree_billing`) fournit le contrat et le service d'émission depuis une commande livrée, mais Ventes n'a pas encore d'implémentation de commandes ni de `OrderQuery` / `OrderStatusUpdater` liés. Le parcours commercial complet et les contrôles qui dépendent de ces éléments restent bloqués. Ne consignez pas un parcours de démonstration comme une recette de ces modules.

## Environnements à vérifier

Utilisez un clone propre de la révision proposée et une base PostgreSQL de test dédiée, vide et sans données à conserver. `RefreshDatabase` peut réinitialiser le schéma de cette base. Ne lancez pas la suite sur une base de développement ou de production.

Depuis la racine du dépôt, relevez la révision et vérifiez qu'aucun changement local ne brouille le résultat :

```powershell
git status --short --branch
git rev-parse HEAD
composer install --no-interaction --prefer-dist
```

### Suite SQLite

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
php artisan test
```

### Suite PostgreSQL

Renseignez les paramètres ci-dessous pour la base dédiée de test, puis exécutez la suite complète. La configuration PHPUnit conserve les variables définies dans l'environnement du processus. Avec le Docker Compose du dépôt, le port PostgreSQL publié sur l'hôte est `55432` par défaut ; utilisez `5432` si votre serveur PostgreSQL local écoute sur ce port.

Avec Docker Compose, démarrez PostgreSQL depuis la racine du dépôt :

```bat
docker compose up -d postgres
docker compose ps postgres
```

Attendez que le service soit `healthy`. Les tests PostgreSQL du Catalogue imposent un nom de base de test commençant par `afree_m03_test_`. Avec les valeurs Docker Compose par défaut (`afree` / `afree_local`), créez une base dédiée comme `afree_m03_test_florent` si elle n'existe pas déjà :

```bat
docker compose exec postgres psql -U afree -d afree_erp -c "CREATE DATABASE afree_m03_test_florent;"
```

Si votre fichier `.env` personnalise `DB_USERNAME`, `DB_PASSWORD` ou `DB_DATABASE`, utilisez ces valeurs à la place des valeurs par défaut ci-dessus. Ne lancez pas les tests sur la base de développement `afree_erp`.

```powershell
$env:APP_ENV = 'testing'
$env:APP_KEY = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='
$env:DB_CONNECTION = 'pgsql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '55432'
$env:DB_DATABASE = 'afree_m03_test_florent'
$env:DB_USERNAME = 'afree'
$env:DB_PASSWORD = 'mot-de-passe-local-de-test'
php artisan test
```

Si PHP n'est pas installé sur le poste, lancez la suite PostgreSQL avec l'image applicative. Les réglages de cache, session, file et mail ci-dessous reproduisent ceux de PHPUnit et évitent de partager l'état Redis de l'application :

```bat
docker compose run --rm -e APP_ENV=testing -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync -e MAIL_MAILER=array -e DB_DATABASE=afree_m03_test_florent -e DB_USERNAME=afree app php artisan test
```

Le test `tests/Feature/SynchronizedModulePermissionsTest.php` est ignoré sur SQLite. Son résultat PostgreSQL doit apparaître comme exécuté, et non ignoré, dans la sortie réelle. Il vérifie qu'après synchronisation un rôle muni du droit client peut lire les clients et les prospects, reçoit `403` sur les fournisseurs, et qu'un membre sans droit fin reçoit `403` sur les clients.

## Scénarios du socle et d'Organisation

La suite automatisée doit couvrir au minimum les cas suivants :

| Domaine | Résultat attendu | Couverture présente |
| --- | --- | --- |
| Premier démarrage | Un seul administrateur initial peut être créé ; les demandes distantes ou suivantes sont refusées. | `tests/Feature/FirstStartTest.php` |
| Comptes et organisation active | Une adhésion valide ouvre l'espace ; un autre espace ou un membre sans permission est refusé. | `tests/Feature/AfreeFoundationTest.php`, `tests/Feature/ModuleLifecycleTest.php` |
| Manifeste et provider | Un provider déclaré dans le manifeste et le Composer du module est chargé ; un provider hors du module est rejeté ; la découverte et le démarrage HTTP de la page de connexion fonctionnent sans le module Organisation. | `tests/Feature/RepositoryProvidersTest.php`, `tests/Unit/ManifestValidatorTest.php` |
| Permissions des manifestes | La synchronisation est répétable et crée les permissions déclarées pour l'administrateur. | `tests/Feature/ModulePermissionsTest.php` |
| Cycle des modules | Les prérequis sont contrôlés, l'activation et la désactivation respectent les droits, et les données restent présentes après désactivation de démonstration. | `tests/Feature/ModuleLifecycleTest.php` |
| Profil Organisation | La fiche est propre à l'organisation active ; lecture seule, modification interdite et accès croisé sont contrôlés. | `tests/Feature/OrganizationProfileTest.php` |
| Droits après synchronisation | Clients et prospects lisibles, fournisseurs interdits, accès client refusé sans droit fin. | `tests/Feature/SynchronizedModulePermissionsTest.php` (PostgreSQL requis) |

Le scénario HTTP crée une copie temporaire du bootstrap, des routes et de la configuration, sans aucun module installé. Il démarre le noyau Laravel et obtient la page `/connexion` en HTTP 200. Cela vérifie le démarrage du socle et cette route publique sans `afree_org` ; les routes qui dépendent d'une organisation active ne sont pas censées fonctionner dans cet état.

## Compte rendu à joindre à la pull request

Complétez ce relevé avec la sortie effective des commandes et les services réellement activés. Laissez un résultat « non exécuté » tant que la commande n'a pas été lancée.

| Champ | Valeur à consigner |
| --- | --- |
| Révision testée (`git rev-parse HEAD`) | `4b260b9` avec changements locaux dans le test HTTP isolé et ce compte rendu |
| PHP et Composer | PHP 8.4 dans l'image Docker `php:8.4-fpm-bookworm`, Composer 2 |
| Modules et versions présents | À relever dans les manifestes de la révision testée |
| Suite complète SQLite | Réussie : 218 tests, 1 ignoré (scénario PostgreSQL), 1 722 assertions |
| Suite complète PostgreSQL | Réussie : 219 tests, 1 714 assertions, base dédiée `afree_m03_test_florent` |
| Scénario PostgreSQL des permissions | Réussi : 1 test, 6 assertions ; clients et prospects autorisés, fournisseurs et accès sans droit refusés |
| Recette réelle dépendant de Stocks, Ventes, Achats, Facturation ou Pilotage | Bloquée : modules réels absents du dépôt |
| Écarts, blocages et fonctionnalités reportées | À compléter après exécution |

Ne remplacez pas ces champs par une réussite supposée à partir de la présence du workflow GitHub. Pour les résultats CI, relevez la révision et les conclusions affichées par les contrôles de la pull request.
