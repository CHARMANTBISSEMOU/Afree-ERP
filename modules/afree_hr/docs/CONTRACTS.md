# Contrats publics — afree_hr

Contrats proposés par M5 à destination des autres modules. Les classes de `Contracts/` sont la seule surface publique du module ; modèles, repositories et tables restent internes.

## Contrats fournis
- `EmployeeQuery` : rechercher un employé par identifiant et lister les employés d'une organisation.
- `LeaveCalendarQuery` : lire les congés approuvés chevauchant une période.
- DTO immuables : `EmployeeSummary`, `LeaveCalendarEntry`.
- Événements immuables versionnés : `EmployeeCreated`, `EmployeeTerminated`, `LeaveRequested`, `LeaveApproved`, `LeaveRejected`.

Chaque événement transporte eventId, occurredAt, organizationId et version. La publication doit être faite afterCommit, après validation de la transaction.

## Sécurité
L'organisation doit provenir du contexte authentifié fourni par le socle, jamais d'une valeur de formulaire considérée comme fiable. Toute implémentation filtre ses lectures par organizationId. Les DTO ne publient ni salaire ni document sensible.

## Dépendance afree_org — à compléter avec Groupe 1
La fiche architecture indique les contrats consommés `DepartmentQuery` et `UserDirectory`, et les événements `UserDeactivated` et `DepartmentCreated`. Le code actuel de `modules/afree_org` ne fournit pas ces interfaces/DTO/événements. M5 ne crée donc pas de faux contrats côté fournisseur : le binding attend la livraison et la validation du Groupe 1.

## Fakes
Les fakes dans `tests/Contract/Fakes` sont destinés aux tests des consommateurs uniquement. Ils ne doivent jamais être enregistrés en production.
