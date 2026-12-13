# Contrats publics — afree_hr

Contrats préparés par M5 (membre du Groupe 9). Ils sont des propositions d'intégration tant que M1 à M4 ne les ont pas validés. Les classes de `src/Contracts` constituent la surface publique envisagée ; modèles, repositories et tables restent internes.

## Contrats fournis

- `EmployeeQuery` : rechercher un employé dans une organisation et lister les employés d'une organisation.
- `LeaveCalendarQuery` : lire les congés approuvés qui chevauchent une période inclusive, avec filtre d'équipe facultatif.
- DTO immuables : `EmployeeSummary`, `LeaveCalendarEntry`.
- Événements immuables versionnés : `EmployeeCreated`, `EmployeeTerminated`, `LeaveRequested`, `LeaveApproved`, `LeaveRejected`.

Chaque événement transporte `eventId`, `occurredAt`, `organizationId` et `version`. La publication réelle reste à brancher sur les opérations métier, après validation de la transaction (`afterCommit`).

## Sécurité et contexte Core

Le middleware Core `Afree\\Base\\Security\\RequireActiveOrganization` vérifie le compte connecté, son appartenance à l'organisation active et la permission passée au middleware. Il place ensuite l'identifiant fiable dans `$request->attributes['organization_id']`.

Le service `Afree\\Base\\Tenancy\\OrganizationContext` expose notamment `allows`, `permits`, `hasRole` et `roleLabels`. Toute lecture ou écriture RH doit être limitée à l'organisation issue de ce contexte, jamais à un identifiant d'organisation fourni par le formulaire.

Le middleware RH `RequireHrActive` vérifie ensuite que le module est actif dans cette organisation. Le préfixe API préparé est `/api/v1/hr`, mais aucune route métier n'est encore déclarée.

## Permissions

La permission `afree.modules.afree_hr.read` correspond à la vérification du middleware Core utilisée par le squelette. Les permissions métier `hr.*` du manifeste sont des propositions de M5 : elles doivent être confirmées avec Core et les membres M1 à M4 avant d'être considérées comme définitives.

## Dépendances non livrées

La documentation d'architecture mentionne les contrats `DepartmentQuery` et `UserDirectory`, ainsi que les événements `UserDeactivated` et `DepartmentCreated`. Le rapport Core reçu au 13 décembre 2026 indique que `UserDirectory` et `UserDeactivated` ne sont pas encore disponibles. M5 ne contourne pas cette absence en lisant directement les tables internes de Core.

## Fakes et limites des tests

Les fakes de `tests/Contract/Fakes` servent uniquement à vérifier la forme et le comportement attendu des contrats côté consommateurs. Ils ne sont jamais enregistrés en production et ne remplacent pas les tests d'intégration contre Core réel.

Le filtre d'équipe du fake de calendrier vérifie le contrat proposé. Il ne prouve pas encore l'isolation réelle entre équipes : M3 doit confirmer le lien employé-équipe et M5 doit tester cette règle avec l'implémentation métier réelle.
