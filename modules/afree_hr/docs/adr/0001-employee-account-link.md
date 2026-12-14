# ADR 0001 — Liaison facultative entre dossier RH et compte

- Statut : accepté pour M1, sous réserve de validation du groupe 1.
- Un dossier `hr_employees` peut référencer un `base_users.id` via `user_id` nullable.
- M1 ne crée jamais de compte. Le compte doit déjà être membre actif de la même organisation (`base_memberships`).
- Un compte ne peut être lié qu'à un seul dossier par organisation (contrainte unique `(organization_id, user_id)`).
- Le dossier sans compte reste un dossier RH valide.
- Une désactivation de l'adhésion ne supprime ni n'altère le dossier employé. Le résolveur ne retourne un dossier que pour une adhésion active et un employé actif. Le schéma actuel `base_users` ne fournit pas de booléen global `active`; une désactivation de compte indépendante de l'adhésion doit être clarifiée avec le groupe 1.
- M4 doit résoudre `employee_id` à partir du compte authentifié et de l'organisation active; il ne doit pas faire confiance à un `employee_id` librement envoyé par l'utilisateur final.

Le schéma `base_users` n'est pas modifié par M1 et aucune clé étrangère inter-module n'est créée.
