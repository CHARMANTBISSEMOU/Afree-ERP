# Contrat public du module Partenaires (v0, non gelé)

Les autres modules n'utilisent que `Afree\Partners\Contracts`. Ils ne lisent jamais nos tables.

| Interface | Méthodes | Utilisée par |
|---|---|---|
| `CustomerQuery` | `findById`, `exists`, `requireActive` | Ventes, Facturation |
| `SupplierQuery` | `findById`, `exists`, `requireActive` | Achats |
| `PartnerSearch` | `search(organisation, terme, rôle, limite)` | Listes de choix |
| `PaymentTermQuery` | `findById`, `listActive` | Ventes, Achats, Facturation |
| `CustomerCommand` | `create(organisation, données)` | CRM |

## Règles

1. Chaque appel reçoit l'identifiant de l'organisation. Une fiche d'une autre organisation est introuvable.
2. `findById` et `exists` renvoient aussi les partenaires archivés. Un nouveau document appelle `requireActive`.
3. Un devis ou une facture recopie le nom et l'adresse à sa création : modifier la fiche ne change pas l'historique.
4. Les objets renvoyés sont immuables (`final readonly`).

Dans leurs tests, les autres modules peuvent aussi utiliser les faux de `Afree\Partners\Testing` (`InMemoryPartnerStore` et les cinq services `InMemory*`).

`PaymentTermQuery` lit les conditions de l'organisation ; `listActive` les classe par délai puis par code.

## Création d'un client : identifiant de la demande

`NewCustomerData.requestId` est obligatoire (1 à 100 caractères).

- L'appelant le choisit, stable pour une même demande, et le renvoie à chaque nouvel essai. Exemple CRM : `crm:prospect:42:conversion`. Ne pas en générer un nouveau à chaque appel.
- Il est propre à l'organisation. Le préfixer par le nom du module appelant évite les collisions.
- Rejouer la demande renvoie la même fiche (mêmes `id` et `reference`), sans rien créer ni modifier. Les autres données du rejeu sont ignorées.
- Une demande refusée (erreur) n'est pas mémorisée.
- Nous ne dédoublonnons jamais sur le nom : deux demandes différentes sans NIU créent deux fiches.
- `correlationId` sert au suivi des traces, pas à reconnaître un rejeu.

## Erreurs

| Exception | Code |
|---|---|
| `PartnerNotFound` | `partners.not_found` |
| `PartnerArchived` | `partners.archived` |
| `DuplicatePartner` (porte `existingId`) | `partners.duplicate_tax_id` |

## Événements

Les classes sont dans `Afree\Partners\Contracts\Events`. Elles sont envoyées après validation de la transaction.

| Nom | Classe | Champs en plus |
|---|---|---|
| `partners.customer.created` | `CustomerCreated` | `categoryId` |
| `partners.customer.updated` | `CustomerUpdated` | |
| `partners.customer.archived` | `CustomerArchived` | `archivedAt` |
| `partners.customer.reactivated` | `CustomerReactivated` | |
| `partners.supplier.created` | `SupplierCreated` | `categoryId` |
| `partners.supplier.updated` | `SupplierUpdated` | |
| `partners.supplier.archived` | `SupplierArchived` | `archivedAt` |
| `partners.supplier.reactivated` | `SupplierReactivated` | |

- Champs communs : `eventId`, `version` (1), `occurredAt`, `organizationId`, `correlationId`, `reference`, `name`.
- Identifiant de la fiche : `customerId` ou `supplierId`, aussi donné par `partnerId()`.
- `toArray()` renvoie la charge utile avec le nom (`event`) ; les valeurs `null` sont omises.
- Pour écouter un rôle entier, on peut viser `CustomerEvent` ou `SupplierEvent` avec `instanceof` (Laravel, lui, écoute la classe exacte).

## À valider avec les groupes 5 à 8

- `NewCustomerData.requestId` : chaque appelant (CRM d'abord) confirme comment il le construit.
- `NewCustomerData.actorUserId` : le module appelant fournit l'utilisateur à l'origine de la création.
- Une fiche qui perd son rôle client n'est plus renvoyée par `CustomerQuery`, même pour un ancien document (idem côté fournisseur). Faut-il la garder lisible ?
- `NewCustomerData` refuse des données invalides avec `InvalidArgumentException`.
- `CustomerCommand` ne vérifie pas les droits : le module appelant en est responsable.
- Adresses : celle marquée par défaut pour le type, sinon la plus ancienne ; `null` s'il n'y en a aucune.
- Condition supprimée : `paymentTermId` reste renseigné et `paymentTermDays` vaut `null`.

Après le gel, tout changement passe par une issue `contract-change`.
