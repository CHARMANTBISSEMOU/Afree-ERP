# Afree-ERP · Socle du groupe 1

Base Laravel 12 et PostgreSQL, à lancer en local. Ce livrable contient l’interface commune, une page Organisation d’aperçu et neuf extensions fictives. Ce ne sont pas les modules métier des autres groupes.

## Comment ça marche ?

1. **Connectez-vous.** Le socle affiche le menu commun et les actions accessibles au compte connecté. La page Organisation reste toujours accessible aux comptes autorisés ; sa fiche métier est à développer séparément.
2. **Ouvrez « Télécharger les extensions ».** Vous verrez les neuf cartes illustrées. Cliquez sur une carte pour lire sa fiche. S’il manque des prérequis, **Tout installer** installe uniquement l’extension choisie et ce qui lui manque. L’extension quitte ensuite le catalogue et ses accès apparaissent dans le menu, selon le rôle du compte.
3. **Regardez les écrans avec des exemples.** Installez Facturation et Pilotage pour voir les chiffres fictifs du tableau de bord. Laissez quelques extensions non installées pour voir aussi les cartes du catalogue. Aucun import de base n’est nécessaire.

**Pour retravailler le design :** vous pouvez modifier la présentation, les couleurs, les illustrations et la disposition des écrans de tout le socle. Conservez les liens, les droits et les parcours déjà fonctionnels. Faites la fiche Organisation dans un module et une branche séparés.

## Premier lancement simplifié (local)

Une fois PostgreSQL démarré, ouvrez dans VS Code le dossier contenant `artisan` et utilisez **Terminal → Nouveau terminal**. Installez les dépendances avec `composer install`, copiez `.env.example` vers `.env` si ce fichier n’existe pas encore, puis exécutez `php artisan key:generate` si aucune clé n’est configurée.

Renseignez votre serveur PostgreSQL local dans `.env` et choisissez un nom de base dédié dans `DB_DATABASE`. Le compte PostgreSQL de développement doit avoir le droit `CREATEDB` si la base n’existe pas.

```powershell
php artisan afree:demarrer
```

La commande crée la base si nécessaire, applique les migrations, puis démarre le serveur sur `http://127.0.0.1:8000/connexion`. Sur une base neuve, l’écran **Premier démarrage** permet de créer votre entreprise et le premier administrateur avec votre propre mot de passe. Sur une base existante, les données sont conservées et l’écran normal de connexion s’affiche. Il est possible d’utiliser `--preparer-seulement` pour préparer la base sans démarrer le serveur, ou `--port=8001` pour utiliser un autre port local.

## Installation manuelle (alternative Windows / PowerShell)

Prérequis : Git, PHP 8.2 ou plus récent avec les extensions Laravel et `pdo_pgsql`, Composer 2 et un serveur PostgreSQL démarré. Les tests utilisent aussi `pdo_sqlite`. Créez une base PostgreSQL **vide et dédiée** avec un utilisateur local autorisé à y créer les tables.

```powershell
git clone -b feat/m01/socle https://github.com/CHARMANTBISSEMOU/Afree-ERP.git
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

Pour les essais : utilisez des données fictives. La création de compte sur invitation fonctionne localement ; les envois e-mail et Telegram ne sont pas raccordés.

## Où modifier quoi ?

- Interface commune : `packages/afree-base/resources/views/layouts/app.blade.php` ; accueil dans `packages/afree-base/resources/views/home.blade.php`.
- Catalogue d’extensions : `packages/afree-base/resources/views/modules/center.blade.php` ; dessins des cartes dans `extension-art.blade.php`, dans ce même dossier.
- Fiche d’installation et dépendances : `packages/afree-base/resources/views/modules/install.blade.php`, avec les paquets d’illustration dans `packages/afree-base/demo-catalog/`.
- Fiche métier Organisation : à développer à part dans `modules/afree_org/`. La page d’aperçu du socle n’est pas la fiche métier. Proposez les changements d’interface commune et d’Organisation dans des branches séparées, en partant du socle publié ; ne travaillez pas directement sur `main`.

Pour lancer les tests, exécutez `php artisan test`. Le fichier `.env`, les clés, les bases PostgreSQL/SQLite, les exports et les données personnelles restent hors de Git.
## Passage de la démonstration aux modules réels

Le catalogue lit actuellement les paquets d’illustration du dossier demo-catalog. N’écrasez pas les fichiers d’aperçu et n’importez pas leur état d’installation dans la vraie base. Avant la recette, raccordez le catalogue de modules métier et testez-le sur une nouvelle base PostgreSQL dédiée, créée par migrations. L’ancienne base de démonstration peut être conservée telle quelle.