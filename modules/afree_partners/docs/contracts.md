<<<<<<< ours
# Contrat public du module Partenaires (v0)

Statut : **proposition**, à valider par les groupes 5 à 8 avant le gel (J2, 28/12).
Après le gel, toute évolution passe par une issue `contract-change`.

Les autres modules utilisent seulement `Afree\Partners\Contracts\`. Ils ne lisent jamais nos tables.
Chaque appel reçoit l'identifiant de l'organisation (`$org`).

## Services

| Interface | Méthodes | Utilisée par |
|---|---|---|
| `CustomerQuery` | `findById(org, id): ?CustomerSummary`, `exists(org, id): bool`, `requireActive(org, id): CustomerSummary` | Ventes, Facturation |
| `SupplierQuery` | les mêmes, avec `SupplierSummary` | Achats |
| `PartnerSearch` | `search(org, term, role = null, limit = 20): list<PartnerOption>` | Ventes, Achats, CRM, Facturation |
| `PaymentTermQuery` | `findById(org, id): ?PaymentTermSummary`, `listActive(org): list<PaymentTermSummary>` | Ventes, Achats, Facturation |
| `CustomerCommand` | `create(org, NewCustomerData): CustomerSummary` | CRM |

## Règles

- `findById` et `exists` voient aussi les partenaires archivés (anciens documents).
- Un **nouveau** document appelle `requireActive`.
- `search` ne renvoie que des partenaires actifs, triés par nom ; la recherche porte sur le nom et la référence.
- Un document copie le nom et l'adresse à sa création.
- `CustomerCommand::create`, selon l'identifiant fiscal :
  - inconnu : crée le client ;
  - déjà client : `DuplicatePartner` (avec l'id existant) ;
  - déjà fournisseur : ajoute le rôle client et renvoie la fiche (la référence `FRN-…` ne change pas) ;
  - fiche archivée : `PartnerArchived`.
- `create` s'exécute dans la transaction de l'appelant.

## Erreurs

| Classe | Code |
|---|---|
| `PartnerNotFound` | `partners.not_found` |
| `PartnerArchived` | `partners.archived` |
| `DuplicatePartner` | `partners.duplicate_tax_id` |

## Événements

`partners.customer.{created,updated,archived,reactivated}` et les mêmes pour `supplier`, version 1,
émis après validation de la transaction. Champs : `eventId`, `event`, `version`, `occurredAt`,
`organizationId`, `correlationId`, `customerId` ou `supplierId`, `reference`, `name`,
`categoryId` (created), `archivedAt` (archived).

Les classes sont encore dans `src/Domain/Partner/Events/`.

## Points à valider

1. Déplacer les événements dans `Contracts/Events` (avec M2-A).
2. Comportement de `create` sur une fiche archivée (CRM).
3. Champs de `NewCustomerData` (CRM).
4. Adresses et conditions de paiement : `null` tant que les tâches B3 et B4 ne sont pas livrées.

## Tester sans notre module réel

```php
$directory = new \Afree\Partners\Testing\InMemoryDirectory();
$directory->bind($this->app);
$id = $directory->addCustomer($org, 'École Les Acacias');
```

Le faux n'émet pas d'événements et `PaymentTermQuery` y reste vide tant qu'on n'ajoute rien.
=======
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

## Erreurs

| Exception | Code |
|---|---|
| `PartnerNotFound` | `partners.not_found` |
| `PartnerArchived` | `partners.archived` |
| `DuplicatePartner` (porte `existingId`) | `partners.duplicate_tax_id` |

## Événements

`partners.customer.*` et `partners.supplier.*` : `created`, `updated`, `archived`, `reactivated`.
Envoyés après validation de la transaction. Leurs classes seront déplacées dans `Contracts/Events` avant le gel.

## À valider avec les groupes 5 à 8

- `NewCustomerData.actorUserId` : le module appelant fournit l'utilisateur à l'origine de la création.
- Une fiche qui perd son rôle client n'est plus renvoyée par `CustomerQuery`, même pour un ancien document (idem côté fournisseur). Faut-il la garder lisible ?
- `NewCustomerData` refuse des données invalides avec `InvalidArgumentException`.
- `CustomerCommand` ne vérifie pas les droits : le module appelant en est responsable.
- Les adresses valent `null` tant que la tâche B3 n'est pas livrée.

Après le gel, tout changement passe par une issue `contract-change`.
>>>>>>> theirs
