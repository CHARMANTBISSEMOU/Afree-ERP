# Afree-ERP — Module Ressources humaines (M1)

M1 couvre les dossiers du personnel : employés, postes, contrats, liaison facultative avec un compte existant, pièces contractuelles privées, événements et écran de consultation.

## Périmètre livré

- Tables `hr_employees`, `hr_job_positions`, `hr_contracts` et `hr_sensitive_access_logs`.
- Matricule, e-mail et compte uniques par organisation; `organization_id` indexé.
- Modèles Eloquent UUID, relations, statuts employé (`active`, `terminated`) et contrat (`draft`, `active`, `ended`, `cancelled`).
- Factories et `HrDemoSeeder` avec données fictives `example.test`.
- API `/api/v1/hr` : employés (liste/recherche/filtres/pagination, création, lecture, modification, sortie, réembauche), postes et contrats.
- API `/api/v1/hr` : départements, équipes et leurs membres; pointages avec consultation filtrée par période et correction tracée.
- Interface Personnel : liste, recherche, filtres, pagination et fiche employé.
- Liaison `user_id` facultative via `base_memberships` active; aucun compte créé par M1.
- Documents contractuels dans le disque privé, contrôles d'accès et journal technique des dépôts/téléchargements.
- Contrats publics `EmployeeAccountResolver`, `EmployeeQuery` (retour DTO `EmployeeSummary`); événements `EmployeeCreated` et `EmployeeTerminated` après commit.
- Traductions françaises et anglaises.

## Sécurité et isolation

Chaque lecture/écriture filtre par `organization_id` issu du middleware du socle. Les permissions M1 sont déclarées dans `module.json`; le gate n'accorde aucun repli implicite. Les routes héritent de `auth`, `RequireActiveOrganization` et `RequireHrActive`. Les identifiants d'organisation et d'acteur ne sont jamais acceptés depuis le corps de la requête.

Un utilisateur disposant de `hr.employee.read_self` ne peut consulter que le dossier résolu pour son propre compte. Les dossiers sont conservés lorsqu'un compte est désactivé; le résolveur renvoie alors `null` si l'adhésion est inactive.

## Routes API

- `GET/POST /api/v1/hr/employees`
- `GET/PATCH/DELETE /api/v1/hr/employees/{employee}` (DELETE déclenche la sortie des effectifs et conserve le dossier)
- `POST /api/v1/hr/employees/{employee}/terminate`
- `POST /api/v1/hr/employees/{employee}/rehire`
- `GET/POST /api/v1/hr/positions`, `GET/PATCH/DELETE /api/v1/hr/positions/{position}` (DELETE désactive le poste)
- `GET/POST /api/v1/hr/contracts`, `GET/PATCH/DELETE /api/v1/hr/contracts/{contract}` (DELETE annule le contrat)
- `POST/GET /api/v1/hr/contracts/{contract}/document`
- `GET/POST /api/v1/hr/departments`, `GET/PUT/DELETE /api/v1/hr/departments/{department}`
- `GET/POST /api/v1/hr/teams`, `GET/PUT/PATCH/DELETE /api/v1/hr/teams/{team}`
- `GET/POST /api/v1/hr/teams/{team}/members`, `DELETE /api/v1/hr/teams/{team}/members/{user}`
- `GET /api/v1/hr/attendance` (filtres `employee_id`, `from`, `to`, `per_page`), `GET /api/v1/hr/attendance/today`
- `POST /api/v1/hr/attendance/check-in`, `POST /api/v1/hr/attendance/check-out`, corrections et historique des corrections
- `GET/POST /api/v1/hr/leaves`, `GET/PATCH/DELETE /api/v1/hr/leaves/{leaveRequest}`, approbation, refus et historique
- `GET/POST /api/v1/hr/leave-types`, `GET/PUT/PATCH/DELETE /api/v1/hr/leave-types/{leaveType}` (suppression = archivage)
- `GET/PUT /api/v1/hr/leave-balances`, `GET/DELETE /api/v1/hr/leave-balances/{balance}`

Interface web : `/espace/afree_hr/employees`, `/espace/afree_hr/leaves` et `/espace/afree_hr/administration` (écrans de gestion et opérations CRUD selon les autorisations RH).

## Permissions

`hr.employee.read`, `hr.employee.read_self`, `hr.employee.create`, `hr.employee.update`, `hr.employee.terminate`, `hr.employee.rehire`, `hr.position.read/create/update/delete`, `hr.contract.read/create/update/delete`, `hr.contract.read_document`, `hr.contract.upload_document`.

Le permissionnement du module (`afree.modules.afree_hr.read`) reste géré par le socle. M5/groupe 1 doit attribuer les codes M1 aux rôles autorisés et confirmer la convention d'autorisation. M1 ne crée ni rôles ni permissions globales.

Les API utilisent les permissions dédiées déclarées dans `module.json`; l'accès général au module ne les accorde pas automatiquement. Les demandes de congé ne peuvent être modifiées que tant qu'elles sont en attente. Leur suppression les annule et conserve l'historique; les congés approuvés ne peuvent être annulés qu'avant leur date de début. Les types sans validation requise passent directement à l’état approuvé et débitent le solde à la demande.

## Installation / tests

Depuis la racine du dépôt, avec PHP et Composer installés :

```bash
composer install
php artisan migrate
php artisan afree:modules:permissions
php artisan test
# tests M1 uniquement (si le bootstrap PHPUnit du dépôt charge les tests du module)
./vendor/bin/phpunit modules/afree_hr/tests
```

Les tests du module se trouvent dans `modules/afree_hr/tests`. Le socle doit charger l'autoload de module pour l'environnement `testing`. Vérifier également `php artisan afree:modules:validate` si la commande est disponible.

## Seed de démonstration

Après migration et création d'une organisation de démonstration, définir `HR_DEMO_ORGANIZATION_ID` avec son UUID, puis exécuter le seeder du module. Le seeder ne crée aucun compte et ne contient aucune donnée réelle.

## Intégration M4

Injecter `Afree\Hr\Contracts\Services\EmployeeAccountResolver` puis appeler `findEmployeeIdByUserId($userId, $organizationId): ?string`. Le résultat est l'UUID du dossier employé actif ou `null`. Ne jamais faire confiance à un `employee_id` client pour le pointage personnel.

## Limites à valider avec M5 / groupe 1

- Confirmation des permissions M1 dans le registre central et affectation aux rôles.
- Confirmation du statut exact de désactivation d'un compte dans le socle. M1 se base actuellement sur `base_memberships.active`.
- Le journal technique M1 est local au module; il devra être raccordé à l'AuditLogger central si le socle en fournit un.
- Les écrans de création/édition HTML ne sont pas inclus : les opérations d'écriture sont exposées par l'API.
