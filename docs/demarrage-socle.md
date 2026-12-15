# Afree-ERP · Socle du groupe 1

Base Laravel 12 et PostgreSQL, à lancer en local. Le dépôt contient le socle commun, le vrai module Organisation et plusieurs modules métier. Le catalogue de démonstration garde des cartes et des données fictives distinctes des modules réels.

## Comment ça marche ?

1. **Connectez-vous.** Le socle affiche les actions accessibles au compte connecté. La fiche officielle de l’entreprise est fournie par `modules/afree_org/` et reste disponible.
2. **Ouvrez « Télécharger les extensions ».** Vous verrez les neuf cartes illustrées. Cliquez sur une carte pour lire sa fiche. S’il manque des prérequis, **Tout installer** installe uniquement l’extension choisie et ce qui lui manque. L’extension quitte ensuite le catalogue et ses accès apparaissent dans le menu, selon le rôle du compte.
3. **Regardez les écrans avec des exemples.** Installez Facturation et Pilotage pour voir les chiffres fictifs du tableau de bord. Laissez quelques extensions non installées pour voir aussi les cartes du catalogue. Aucun import de base n’est nécessaire.

Les aperçus de démonstration ne remplacent pas les parcours métiers des modules réels. La fiche Organisation et chaque module gardent leurs routes, données et droits dans leur propre dossier.

## Premier lancement simplifié (local)

### Avec Docker Compose (recommandé)

Prérequis : Docker Desktop avec Docker Compose v2. Depuis un terminal compatible Make (WSL ou Git Bash sous Windows), lancez :

```sh
make up
```

La commande prépare `.env` s’il manque, construit l’application, génère les ressources Vite, démarre PostgreSQL, Redis, Mailpit, PHP-FPM et Nginx, crée une clé si nécessaire et applique les migrations. Ouvrez `http://127.0.0.1:8000/connexion`. Mailpit est disponible sur `http://127.0.0.1:8025`. `make down` arrête les conteneurs et conserve les données PostgreSQL dans le volume Docker.

Pour PowerShell sans Make, exécutez les mêmes étapes explicitement :

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
docker compose --profile tools run --rm assets
docker compose up -d --build --wait
if ((Select-String -Path .env -Pattern '^APP_KEY=$' -Quiet)) { docker compose exec app php artisan key:generate }
docker compose exec app php artisan migrate
```

Pour arrêter l’application sans effacer la base : `docker compose down`. N’utilisez pas `docker compose down -v` sur une base à conserver.

### Installation PHP et PostgreSQL locaux

Une fois PostgreSQL démarré, ouvrez dans VS Code le dossier contenant `artisan` et utilisez **Terminal → Nouveau terminal**. Installez les dépendances avec `composer install`, copiez `.env.example` vers `.env` si ce fichier n’existe pas encore, puis exécutez `php artisan key:generate` si aucune clé n’est configurée.

Renseignez votre serveur PostgreSQL local dans `.env` et choisissez un nom de base dédié dans `DB_DATABASE`. Le compte PostgreSQL de développement doit avoir le droit `CREATEDB` si la base n’existe pas.

```powershell
php artisan afree:demarrer
```

La commande crée la base si nécessaire, applique les migrations, puis démarre le serveur sur `http://127.0.0.1:8000/connexion`. Sur une base neuve, l’écran **Premier démarrage** permet de créer votre entreprise et le premier administrateur avec votre propre mot de passe. Sur une base existante, les données sont conservées et l’écran normal de connexion s’affiche. Il est possible d’utiliser `--preparer-seulement` pour préparer la base sans démarrer le serveur, ou `--port=8001` pour utiliser un autre port local.

## Installation manuelle (alternative Windows / PowerShell)

Prérequis : Git, PHP 8.4 ou plus récent avec les extensions Laravel et `pdo_pgsql`, Composer 2 et un serveur PostgreSQL démarré. Les tests utilisent aussi `pdo_sqlite`. Créez une base PostgreSQL **vide et dédiée** avec un utilisateur local autorisé à y créer les tables.

```powershell
git clone https://github.com/CHARMANTBISSEMOU/Afree-ERP.git
cd Afree-ERP
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Dans `.env`, configurez `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD` selon votre installation. Ne partagez jamais ce fichier. Sur macOS/Linux, remplacez `Copy-Item` par `cp`.

```powershell
php artisan migrate
php artisan afree:initialiser papeterie admin@example.test
php artisan serve --host=127.0.0.1 --port=8000
```

Utilisez un mot de passe local d’au moins douze caractères quand la commande vous le demande. Ouvrez `http://127.0.0.1:8000/connexion`, connectez-vous avec `admin@example.test`, puis cliquez sur **Télécharger les extensions**. Au premier lancement, les neuf cartes sont visibles. Pour essayer un raccordement complet, ouvrez **Facturation**, puis **Tout installer**. Les seuls prérequis manquants s’installent avec elle ; vous pourrez choisir de l’ouvrir ou de revenir au catalogue. Activez **Pilotage** pour voir son tableau de bord d’illustration.

Pour les essais : utilisez des données fictives. La création de compte sur invitation fonctionne localement ; l’envoi e-mail n’est pas raccordé et [l’envoi Telegram](invitations-telegram.md) est désactivé tant qu’aucun compte dédié n’est configuré.

## Où modifier quoi ?

- Interface commune : `packages/afree-base/resources/views/layouts/app.blade.php` ; accueil dans `packages/afree-base/resources/views/home.blade.php`.
- Catalogue d’extensions : `packages/afree-base/resources/views/modules/center.blade.php` ; dessins des cartes dans `extension-art.blade.php`, dans ce même dossier.
- Fiche d’installation et dépendances : `packages/afree-base/resources/views/modules/install.blade.php`, avec les paquets d’illustration dans `packages/afree-base/demo-catalog/`.
- Fiche métier Organisation : `modules/afree_org/` (provider, routes, migrations, vues et README du module).

Pour lancer toute la suite, socle et modules compris, exécutez `php artisan test`. Les tests locaux utilisent SQLite en mémoire par défaut. Pour vérifier PostgreSQL, configurez `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD`, puis lancez la même commande. GitHub Actions exécute les deux configurations sur chaque pull request vers `main`.
## Passage de la démonstration aux modules réels

Le catalogue de démonstration lit les paquets d’illustration de `packages/afree-base/demo-catalog/`. N’écrasez pas ces fichiers d’aperçu et ne réutilisez pas leur état d’installation dans une base de recette. Les providers des vrais modules sont chargés depuis `modules/*/module.json` ; leurs migrations s’exécutent sur la base commune. La recette complète attend encore les modules métier manquants du dépôt. Utilisez une base PostgreSQL vide et dédiée pour les essais d’intégration.
