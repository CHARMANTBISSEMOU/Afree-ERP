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
