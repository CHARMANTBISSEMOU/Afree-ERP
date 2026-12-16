# Module M02 — Partenaires (`afree_partners`)

Ce module conserve le registre commun des clients et des fournisseurs d’Afree-ERP. Son code est dans `modules/afree_partners/` ; il s’appuie sur le socle `afree_base` pour l’organisation active, les comptes, les permissions et le cycle de vie des modules.

## Ce que le module fait

- Enregistre une fiche unique par tiers. Une fiche peut être client, fournisseur ou les deux.
- Crée, affiche, modifie, archive et réactive les fiches. Une fiche archivée reste en base afin de préserver les références des anciens documents.
- Attribue une référence stable : `CLI-AAAA-NNNN` pour un client (y compris une fiche mixte) et `FRN-AAAA-NNNN` pour un fournisseur seul.
- Limite les lectures et les écritures à l’organisation courante. Une même référence ou un même identifiant fiscal renseigné ne peut pas être réutilisé dans cette organisation.
- Fournit des annuaires web et des listes JSON de clients et de fournisseurs, avec recherche, filtres, tri et pagination.
- Expose des contrats que les autres modules peuvent appeler sans lire directement les tables de M02. Le CRM peut notamment demander la création rejouable d’un client.
- Émet des événements versionnés lors de la création, modification, archivage et réactivation d’un client ou d’un fournisseur.

Les coordonnées actuellement stockées directement sur une fiche comprennent le courriel, le téléphone, le site web, le courriel de facturation client et le courriel de commande fournisseur. Dans cette version, il n’existe pas encore de gestion de plusieurs contacts ou de plusieurs adresses par partenaire. `AddressSummary` décrit une forme d’adresse publique, mais les migrations de ce module ne créent pas de table d’adresses. De même, le manifeste déclare la permission `partners.import.run`, mais aucun import CSV n’est fourni ici.

## Points d’entrée

| Parcours | URL ou route | Détail |
|---|---|---|
| Annuaire client | `/espace/afree_partners/clients` | Recherche sur nom, nom commercial, référence, identifiant fiscal, courriel et téléphone ; filtres d’état/catégorie, tri et pagination. |
| Annuaire fournisseur | `/espace/afree_partners/fournisseurs` | Même annuaire, limité aux fiches portant le rôle fournisseur. |
| Fiches web | `/espace/afree_partners/fiche/{uuid}` | Afficher, modifier, archiver ou réactiver une fiche selon les permissions. |
| Liste JSON clients | `GET /api/v1/partners/clients` | Lecture seule ; paramètres `q`, `status`/`state`, `category_id`, `sort`, `direction`, `page`, `per_page`. |
| Liste JSON fournisseurs | `GET /api/v1/partners/fournisseurs` | Même contrat de lecture seule, limité au rôle fournisseur. |

Les pages web portent aussi les formulaires de création et de modification. Les routes JSON ne créent ni ne modifient les fiches dans cette version. La pagination JSON utilise 15 fiches par défaut et accepte au maximum 100 fiches par page.

## Parcours d’une création depuis l’écran

1. `routes/web/partner.php` associe l’URL à `PartnerController` et exige une session, une organisation active et l’activation du module.
2. `StorePartnerRequest` vérifie les champs et les droits d’accès. Elle transforme ensuite les données validées en `PartnerInput`.
3. `PartnerController` construit l’acteur (`Actor`) et appelle le cas d’usage `CreatePartner`. Le contrôleur traduit le résultat ou l’erreur en page web ou en réponse JSON.
4. `CreatePartner` applique les règles du domaine, ouvre une transaction et demande une référence à `ReferenceGenerator`.
5. `PartnerWriter` remplit et enregistre le modèle `Partner`. La contrainte unique en base protège aussi contre deux créations concurrentes ; un identifiant fiscal déjà utilisé devient une erreur métier `DuplicatePartner`.
6. `PartnerEvents` prépare un événement pour chaque rôle de la fiche. Laravel ne le distribue qu’après validation de la transaction.

La modification, l’archivage et la réactivation suivent le même découpage : le contrôleur reçoit la requête, un cas d’usage applique l’opération, le domaine garde les règles, puis les événements informent les modules abonnés.

## Repères POO et organisation du code

Le module est séparé en couches. Une **interface** dans `Contracts` fixe ce qu’un autre module peut demander ; une classe de `Infrastructure` fournit l’implémentation réelle. Les cas d’usage de `Application` composent les objets dont ils ont besoin. Les classes de `Domain` portent les règles métier. Cette séparation évite qu’un contrôleur HTTP ou un module consommateur dépende directement de la base de données.

- **Encapsulation** : `PartnersGate` centralise les contrôles d’accès ; `PartnerRules` centralise les règles indépendantes de Laravel.
- **Composition et injection de dépendances** : les cas d’usage reçoivent leurs collaborateurs dans leur constructeur au lieu de les créer eux-mêmes.
- **Interfaces et polymorphisme** : `CustomerCommand` ou `CustomerQuery` peuvent être fournis par une classe réelle ou un faux en mémoire sans changer le code appelant.
- **Immutabilité** : les objets de transfert publics (`Dto`) sont `final readonly` ; leur contenu ne change pas après leur création.
- **Héritage ciblé** : `PartnerEvent` fournit les champs et le format communs ; les classes d’événement spécialisées définissent leur nom et leurs données propres.
- **Enums** : `PartnerKind` et `PartnerStatus` limitent les valeurs acceptées au lieu de laisser circuler des chaînes libres.

## Carte des fichiers

Tous les chemins ci-dessous sont relatifs à `modules/afree_partners/`.

### Configuration et activation

| Fichier | Rôle |
|---|---|
| `module.json` | Identifiant, dépendance au socle, permissions, menus, contrats et événements déclarés au chargeur de modules. |
| `composer.json` | Autoload PSR-4 et provider Laravel du paquet. |
| `config/partners.php` | Préfixes des références et options du module. |
| `src/PartnersServiceProvider.php` | Enregistre les contrats, migrations, vues, traductions, routes et commande du module. |
| `src/Console/SyncPartnerPermissions.php` | Crée les permissions déclarées et les attribue au rôle demandé (option `--role`, `admin` par défaut). |
| `src/Security/EnsurePartnersActive.php` | Vérifie que le module est installé/actif avant d’ouvrir ses routes. |
| `src/Security/PartnersGate.php` | Décide si un utilisateur peut lire ou modifier les rôles client/fournisseur. |

### Domaine et cas d’usage

| Fichier | Rôle |
|---|---|
| `src/Domain/Partner/Partner.php` | Modèle Eloquent d’une fiche et filtre par organisation. |
| `src/Domain/Partner/PartnerKind.php` | Enum du type de tiers : société ou personne. |
| `src/Domain/Partner/PartnerStatus.php` | Enum du statut actif ou archivé. |
| `src/Domain/Partner/PartnerRules.php` | Normalisation de l’identifiant fiscal, validation des rôles et formatage de référence. |
| `src/Domain/Partner/PartnerRuleViolation.php` | Erreur déclenchée quand une règle métier n’est pas respectée. |
| `src/Domain/Partner/DuplicatePartner.php` | Erreur métier pour un identifiant fiscal déjà utilisé. |
| `src/Application/Partner/Actor.php` | Organisation, utilisateur et identifiant de corrélation de l’action. |
| `src/Application/Partner/PartnerInput.php` | Données validées qui passent de HTTP à la couche Application. |
| `src/Application/Partner/PartnerWriter.php` | Remplit et sauvegarde le modèle ; traduit la collision d’identifiant fiscal. |
| `src/Application/Partner/CreatePartner.php` | Crée une fiche client, fournisseur ou mixte dans une transaction. |
| `src/Application/Partner/UpdatePartner.php` | Modifie une fiche sans changer sa référence. |
| `src/Application/Partner/ArchivePartner.php` | Archive une fiche sans la supprimer. |
| `src/Application/Partner/ReactivatePartner.php` | Réactive une fiche archivée. |
| `src/Application/Partner/PartnerEvents.php` | Construit et distribue les événements associés aux rôles de la fiche. |
| `src/Application/Listing/PartnerListing.php` | Construit la requête commune utilisée par l’annuaire et l’API de liste. |
| `src/Application/Commands/CreateCustomer.php` | Adaptateur du contrat public qui permet au CRM de créer un client de façon rejouable. |
| `src/Infrastructure/Partner/ReferenceGenerator.php` | Incrémente le compteur transactionnel de références par organisation, préfixe et année. |

### Contrats publics pour les autres modules

| Fichier | Rôle |
|---|---|
| `src/Contracts/Services/CustomerCommand.php` | Contrat de création d’un client depuis un autre module. |
| `src/Contracts/Services/CustomerQuery.php` | Lecture d’un client par organisation et vérification qu’il est actif. |
| `src/Contracts/Services/SupplierQuery.php` | Lecture d’un fournisseur par organisation et vérification qu’il est actif. |
| `src/Contracts/Services/PartnerSearch.php` | Recherche de partenaires pour alimenter une liste de choix. |
| `src/Contracts/Services/PaymentTermQuery.php` | Contrat de lecture des conditions de paiement ; seule la version en mémoire est fournie pour l’instant. |
| `src/Contracts/Dto/CustomerSummary.php` | Instantané client transmis aux consommateurs. |
| `src/Contracts/Dto/SupplierSummary.php` | Instantané fournisseur transmis aux consommateurs. |
| `src/Contracts/Dto/PartnerOption.php` | Résultat compact de recherche pour un choix dans une liste. |
| `src/Contracts/Dto/NewCustomerData.php` | Données nécessaires à une création de client par un module consommateur. |
| `src/Contracts/Dto/AddressSummary.php` | Forme publique d’une adresse destinée aux documents consommateurs. |
| `src/Contracts/Dto/PaymentTermSummary.php` | Forme publique d’une condition de paiement. |
| `src/Contracts/Dto/PartnerStatus.php` | Statut public, indépendant de l’enum du modèle Eloquent. |
| `src/Contracts/Exceptions/PartnerNotFound.php` | Erreur publique pour une fiche absente dans l’organisation demandée. |
| `src/Contracts/Exceptions/PartnerArchived.php` | Erreur publique lorsqu’un nouveau document tente d’utiliser une fiche archivée. |
| `src/Contracts/Exceptions/DuplicatePartner.php` | Erreur publique de doublon, avec l’identifiant de la fiche existante. |

Les événements publics se trouvent dans `src/Contracts/Events/`. `PartnerEvent.php` porte les métadonnées communes ; `CustomerEvent.php` et `SupplierEvent.php` regroupent les événements par rôle. Chaque groupe contient `*Created.php`, `*Updated.php`, `*Archived.php` et `*Reactivated.php`.

### Accès aux données et adaptation HTTP

| Fichier | Rôle |
|---|---|
| `src/Infrastructure/Queries/FindsPartners.php` | Recherche une fiche par identifiant en imposant l’organisation. |
| `src/Infrastructure/Queries/EloquentCustomerQuery.php` | Implémentation Eloquent de `CustomerQuery`. |
| `src/Infrastructure/Queries/EloquentSupplierQuery.php` | Implémentation Eloquent de `SupplierQuery`. |
| `src/Infrastructure/Queries/EloquentPartnerSearch.php` | Recherche Eloquent par nom, nom commercial ou référence. |
| `src/Infrastructure/Queries/SummaryMapper.php` | Convertit un modèle interne en DTO public. |
| `src/Http/Partner/PartnerController.php` | Gère les écrans et les réponses de la fiche. |
| `src/Http/Partner/PartnerDirectoryController.php` | Affiche l’annuaire filtré des clients ou fournisseurs. |
| `src/Http/Partner/PartnerRequest.php` | Règles communes de validation et d’autorisation des fiches. |
| `src/Http/Partner/StorePartnerRequest.php` | Validation des créations. |
| `src/Http/Partner/UpdatePartnerRequest.php` | Validation et autorisation des mises à jour. |
| `src/Http/Partner/PartnerResource.php` | Forme stable d’une fiche dans les réponses JSON. |
| `src/Http/Listing/PartnerListRequest.php` | Valide filtres, tri et taille de page de l’annuaire/API. |
| `src/Http/Api/PartnerListController.php` | Vérifie les droits puis renvoie une liste JSON paginée. |
| `src/Http/Api/ApiProblemResponses.php` | Uniformise les erreurs de l’API au format Problem Details. |
| `routes/web/partner.php` | URLs des annuaires et des fiches dans l’espace web. |
| `routes/api/partners.php` | URLs de lecture JSON des listes clients et fournisseurs. |

### Données, vues et ressources

| Emplacement | Rôle |
|---|---|
| `migrations/2026_12_16_000100_create_partners_partners_table.php` | Table principale, rôles, statuts, contraintes et index par organisation. |
| `migrations/2026_12_16_000200_create_partners_sequences_table.php` | Compteurs de références lisibles. |
| `migrations/2026_12_16_000300_add_role_contact_emails_to_partners.php` | Courriels de facturation et de commande selon le rôle. |
| `migrations/2026_12_16_000400_create_partners_customer_requests_table.php` | Identifiants de demande utilisés pour empêcher les doublons lors d’un rejeu CRM. |
| `database/factories/PartnerFactory.php` | Fabrique de fiches pour les tests et les données de démonstration. |
| `resources/views/fiche/` | Formulaire, affichage d’une fiche et champ de formulaire réutilisable. |
| `resources/views/directory/` | Page, styles et aperçu visuel des annuaires. |
| `resources/lang/fr/partners.php`, `resources/lang/en/partners.php` | Libellés et messages français et anglais. |
| `docs/openapi.yaml` | Description de l’API publique. |
| `docs/contracts.md` | Contrats, événements, erreurs et règles d’intégration. |
| `docs/adr/` | Décisions d’architecture consignées pour le module. |
| `docs/integration-m2-c.md` | Checklist d’intégration de l’interface et de l’API avec le socle. |

### Tests et faux en mémoire

`src/Testing/` fournit `InMemoryPartnerStore` et les adaptateurs `InMemoryCustomerCommand`, `InMemoryCustomerQuery`, `InMemorySupplierQuery`, `InMemoryPartnerSearch` et `InMemoryPaymentTermQuery`. Ils permettent aux modules consommateurs de tester leur code sans base de données.

Les tests de `tests/Unit/` vérifient les règles et les faux ; `tests/Feature/Partner/` vérifie écrans, API, permissions et cycle de vie ; `tests/Contract/` vérifie les promesses publiques ; `tests/Integration/` vérifie les branchements avec la base et le socle. `tests/Support/PartnersTestHelpers.php` partage les préparatifs de tests.

## Installation, droits et données de démonstration

1. Jouer les migrations du socle et du module : `php artisan migrate`.
2. Initialiser les permissions du module en local (repli D3) : `php artisan partners:permissions --role=admin`.
3. Permissions déclarées dans `module.json` :
   - `partners.customer.read`, `partners.customer.create`, `partners.customer.update`, `partners.customer.archive`
   - `partners.supplier.read`, `partners.supplier.create`, `partners.supplier.update`, `partners.supplier.archive`
   - `partners.import.run`, `partners.settings.manage`
4. Charger les données fictives de démonstration (thème Papeterie : école cliente, 2 fournisseurs, 1 tiers mixte) : voir [`docs/demo.md`](docs/demo.md) et `database/seeders/DemoSeeder.php`.

## Tests et qualité

```bash
# Suite complète du module (SQLite en mémoire)
php artisan test modules/afree_partners/tests

# Vérification sur PostgreSQL (base dédiée, jamais la base de développement)
DB_CONNECTION=pgsql DB_DATABASE=afree_test php artisan test modules/afree_partners/tests

# Vérification du style PER-CS (Pint)
vendor/bin/pint --test modules/afree_partners
```

## Documentation complémentaire

- [`CHANGELOG.md`](CHANGELOG.md) : historique des versions et PR du module.
- [`docs/demo.md`](docs/demo.md) : scénario de démonstration pas à pas sur base neuve.
- [`docs/maquettes-m2-b.md`](docs/maquettes-m2-b.md) : maquettes des onglets Contacts, Adresses et de l'écran Réglages.
- [`docs/contracts.md`](docs/contracts.md) et [`docs/openapi.yaml`](docs/openapi.yaml) : contrats publics et spécification API.

## Points qui restent à confirmer

- L’import CSV n’est pas implémenté dans ce module malgré le code de permission présent dans le manifeste.
- `PaymentTermQuery` a son contrat et un faux en mémoire, en attente du branchement Eloquent sur `partners_payment_terms` (B4).
- La checklist d’intégration `docs/integration-m2-c.md` contient encore des cases ouvertes, notamment pour l’API, la navigation et la recette sur les deux bases.

### Historique commercial

La fiche indique les dix dernières commandes client et factures côté client, et les
dix dernières commandes d’achat côté fournisseur, avec un lien vers chaque document.
Le compteur inclut tous les documents de la catégorie, même les brouillons et les
annulations, pas seulement les opérations affichées ni les achats terminés.
Le registre ne lit aucune table métier des autres modules : les historiques viennent
des contrats publics de Ventes, Achats et Facturation. La lecture exige l’accès au
module source et à l’opération concernée dans l’organisation active. Une source
inaccessible est distinguée d’une liste autorisée mais vide.
