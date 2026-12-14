# Bloc Congés (M3)

## Règles

- Les jours ouvrés sont du lundi au vendredi; les jours fériés ne sont pas déduits.
- Les soldes sont annuels. Une demande sur deux années réserve/débite chaque solde séparément.
- Un type avec `requires_approval` réserve les jours à la demande; l'approbation débite et le refus libère la réservation.
- Un type sans approbation débite les jours immédiatement.
- Un motif est obligatoire lors d'un refus.
- Les chevauchements sont interdits entre demandes en attente et approuvées, indépendamment du type.
- La soumission verrouille le dossier employé pour sérialiser les demandes simultanées; la décision verrouille demande et soldes dans une transaction avec retries.
- Chaque modification de solde et de demande est journalisée dans `hr_leave_request_history`.

## API

- `GET /api/v1/hr/leaves` : demandes du compte courant; `employee_id` explicite est réservé au périmètre managé.
- `POST /api/v1/hr/leaves` : soumettre pour soi-même, ou pour un employé de son périmètre.
- `POST /api/v1/hr/leaves/{id}/approve` et `/reject` : exigent `hr.leave.approve` **et** une appartenance au périmètre de l'approbateur.
- `GET /api/v1/hr/leaves/{id}/history` : historique de sa demande ou d'une demande managée.
- La page `/espace/afree_hr/leaves` présente le solde courant et permet à l'employé de créer et suivre ses demandes.

Les demandes sont limitées à l'organisation active par le middleware RH et les requêtes de persistance. `DatabaseLeaveScope` vérifie le responsable `hr_teams.lead_user_id`, puis relie `hr_team_members.user_id` à `hr_employees.user_id` dans la même organisation. En l'absence des tables M2, l'approbation échoue fermée.

`LeaveCalendarQuery` ne retourne que les absences approuvées et les dates/employés, sans motif. Le consommateur doit lui fournir les employés dont il a déjà vérifié la visibilité.

## Tests

Les tests ciblés sont `tests/Unit/Domain/Leave/LeaveRequestTest.php` et `tests/Feature/Leave/`.
