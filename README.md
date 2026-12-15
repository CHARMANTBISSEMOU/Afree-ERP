# Afree-ERP

Afree-ERP est un projet académique de développement web en PHP orienté objet. Les dix groupes construisent **une seule application de gestion d’entreprise**, avec un socle commun et des modules métier qui s’installent selon les besoins.

Une papeterie peut, par exemple, commander des ramettes à un fournisseur, les réceptionner en stock, les vendre à une école, puis facturer et suivre le règlement. Chaque étape réutilise le travail de l’étape précédente.

## Où en est le projet ?

- **Disponible pour essai local** : le [socle et son guide de démarrage](docs/demarrage-socle.md), la fiche métier Organisation et les modules Partenaires, Catalogue, CRM et Ressources humaines présents dans le dépôt.
- **À intégrer** : les modules Stocks, Ventes, Achats et Pilotage. Facturation possède un service d’intégration pour les commandes entièrement livrées, mais attend encore l’implémentation réelle de Ventes et ses écrans. Le catalogue de démonstration et ses chiffres restent fictifs ; les envois réels d’e-mails et de messages Telegram ne sont pas raccordés.
- **Captures d’écran** : à ajouter après validation de l’interface, avec des données fictives uniquement.

## Lancer le socle sur votre PC

1. Clonez le dépôt et partez de `main` à jour, ou de la branche de socle indiquée par le groupe 1 tant que ses demandes de fusion sont ouvertes.
2. Dans **VS Code → Fichier → Ouvrir le dossier**, ouvrez le dossier qui contient `artisan` et `composer.json`.
3. Avec Docker Compose, lancez `make up` depuis WSL ou Git Bash. Pour une installation PHP locale, suivez le [guide de démarrage](docs/demarrage-socle.md) et lancez `php artisan afree:demarrer`.
4. Ouvrez [la page de connexion locale](http://127.0.0.1:8000/connexion). Sur **Premier démarrage**, créez votre administrateur avec vos propres identifiants. Le lien **Extensions installées** donne accès aux écrans de désinstallation ; Organisation reste permanente.

### Relancer sur Windows sans toucher à la base

Si le projet est déjà configuré, double-cliquez sur **`demarrer.cmd`** à la racine, ou lancez **`.\demarrer.cmd`** dans le terminal. Ouvrez dans Edge le lien affiché. Le lanceur essaie le port 8000, puis les ports suivants s’il est occupé. Arrêtez le serveur avec **Ctrl+C**.

Ce lanceur ne crée pas de base et ne lance pas les migrations. Pour une première installation, suivez le [guide de démarrage](docs/demarrage-socle.md).

## Architecture

**Technologies :** PHP 8.4 ou plus récent, Laravel 12, Blade, PostgreSQL, Git et GitHub. Les tests Laravel peuvent utiliser une base SQLite en mémoire.

| Partie | Responsabilité |
| --- | --- |
| Socle commun | Connexion, comptes, permissions, organisation active, identité visuelle, menu et cycle d’installation des extensions. |
| Organisation | Fiche de l’entreprise : identité, coordonnées officielles, devise et emplacements pour les onglets complémentaires. Elle reste disponible et ne se désinstalle pas. |
| Modules métier | Écrans, règles et données de chaque activité. Le socle n’a pas à connaître chaque activité pour afficher ses accès. |
| PostgreSQL | Une base commune pour l’application intégrée. Chaque module crée et maintient ses propres tables par migrations. |

### Arborescence de référence

```text
Afree-ERP/
├── app/                         Application Laravel
├── routes/                      Routes communes
├── packages/afree-base/          Socle, interface partagée et catalogue de démonstration
├── modules/                     Modules métier, un dossier par module
│   └── afree_<module>/
│       ├── module.json          Identité, version, dépendances et points d’entrée
│       ├── src/Contracts/       Interfaces utilisables par les autres modules
│       ├── routes/              Adresses des écrans et opérations du module
│       ├── migrations/          Création et évolution de ses tables
│       ├── resources/          Vues et ressources du module
│       ├── docs/                Contrats et instructions de test
│       └── tests/               Tests du module
├── tests/                       Tests du socle et d’intégration
├── .github/CODEOWNERS            Relecteurs pour la branche protégée
└── .github/workflows/tests.yml   Tests automatisés SQLite et PostgreSQL
```

Les chemins ci-dessus décrivent l’organisation cible. Avant la fusion du socle, utilisez sa branche pour les essais locaux ; ensuite, travaillez à partir de main.

## Répartition des dix groupes

| Groupe | Module | Travail et raccordement attendu |
| --- | --- | --- |
| 1 | Socle et Organisation | Livrer séparément le socle et la fiche de l’entreprise. Donner les règles communes et vérifier l’intégration. |
| 2 | Partenaires | Tenir un registre unique des clients et fournisseurs. Une fiche peut avoir les deux rôles. Achats, Ventes et CRM réutilisent ce registre. |
| 3 | Catalogue | Gérer les références des produits et services, leurs prix et taxes. Fournir l’identité et le caractère stockable des articles. |
| 4 | Stocks | Gérer mouvements, quantités disponibles et réservations. **Attendre que le vrai Catalogue du groupe 3 soit validé** avant de commencer le raccordement et le développement Stocks. |
| 5 | Ventes | Transformer les devis en commandes et suivre les livraisons. Utiliser les clients de Partenaires, les articles de Catalogue et les réservations de Stocks. |
| 6 | Achats | Commander aux fournisseurs, approuver les commandes et suivre les réceptions. La réception réelle passe par Stocks ; Ventes n’est pas un prérequis. |
| 7 | CRM | Gérer prospects, opportunités et relances. Convertir un prospect en client dans Partenaires sans créer de doublon. |
| 8 | Facturation | Émettre les factures à partir des ventes livrées, enregistrer les paiements et gérer les avoirs. S’appuyer sur Partenaires et Ventes. |
| 9 | Ressources humaines | Gérer les employés, équipes, absences et congés. Les comptes de connexion restent gérés par le socle. La paie est hors périmètre. |
| 10 | Pilotage | Afficher les indicateurs, rapports et alertes. Lire les chiffres fournis par les modules sans modifier leurs données. |

Le socle est commun à tous. Quand un groupe peut avancer avec des exemples fictifs, précisez d’abord avec le groupe fournisseur **la fonction à appeler, les informations à lui donner, le résultat attendu et les erreurs à gérer**. Une simulation permet de développer ; elle ne remplace pas la validation avec le vrai module.

## Règles d’intégration

1. **Chaque module possède ses données.** Les données métier sont rattachées à l’organisation active (`organization_id`). On ne lit ni ne modifie directement les tables d’un autre module : on passe par son interface publique. Exemple : Ventes demande à Stocks de réserver des cahiers ; seul Stocks vérifie la quantité et enregistre la réservation.
2. **Le module déclare ce qu’il ajoute.** Ses routes, menus et éventuels onglets d’Organisation sont définis dans le module, sans copier ses écrans dans le socle. Une extension doit être active et l’utilisateur autorisé pour que ses accès apparaissent.
3. **Les dépendances sont visibles avant l’installation.** En démonstration, **Tout installer** ajoute uniquement l’extension demandée et les prérequis manquants. La désinstallation de démonstration conserve les données. Pour la recette, les paquets métier seront raccordés à un catalogue distinct et testés sur une nouvelle base. Ne réutilisez pas les états d’installation de la démo.

## Travailler avec GitHub

1. Clonez le dépôt et lancez-le sur votre PC avec le [guide du socle](docs/demarrage-socle.md). Utilisez votre propre base PostgreSQL et vos propres identifiants.
2. Utilisez la branche attribuée à votre tâche, du type `feat/m03/nom-de-la-tache`. Suivez le point de départ indiqué par le groupe 1 tant que le socle n’est pas sur `main`.
3. Commitez seulement vos fichiers. Un clone contient tous les modules pour pouvoir les tester ; cela ne veut pas dire que votre commit doit les inclure. Vérifiez `git diff --cached --name-only` avant le commit et **Files changed** dans la pull request.
4. Dans la pull request, indiquez ce qui change, quels modules sont nécessaires, comment reproduire le test et ce que vous n’avez pas encore pu vérifier. **Aucun push direct sur `main` : un relecteur du groupe 1 désigné dans CODEOWNERS doit approuver avant fusion.**

Toute la suite socle et modules se lance avec `php artisan test`. Elle utilise SQLite en mémoire par défaut ; GitHub Actions l’exécute aussi sur PostgreSQL. Ne poussez jamais `.env`, mots de passe, jetons, sauvegardes ou bases de données, même fictives. Partagez seulement le code, les migrations et les scripts qui recréent les exemples.

Pour consigner une validation reproductible du socle et d'Organisation, suivez le [protocole de recette finale du groupe 1](docs/recette-groupe-1.md). Il distingue les contrôles exécutables avec les modules présents des parcours ERP encore bloqués par les modules métier absents.

## Valider l’ensemble avant la présentation

Sur un clone propre et une base PostgreSQL dédiée, rejouez le parcours : **commander → réceptionner → réserver → vendre → livrer → facturer → enregistrer un paiement → vérifier le tableau de bord**. Contrôlez aussi qu’un utilisateur sans autorisation ne peut pas accéder directement à une page ou à une opération réservée. Un test qui n’a fonctionné qu’avec une simulation ne suffit pas à valider le raccordement.
