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
