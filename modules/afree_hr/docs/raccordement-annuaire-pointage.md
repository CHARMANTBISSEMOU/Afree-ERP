# Raccordement du pointage au dossier du personnel

La branche `feat/m09/dossiers-personnel` pointe sur `9d5c694`. Elle ne livre encore aucun modèle, stockage ou service pour relier un compte à un dossier RH. La branche des contrats RH propose `EmployeeQuery` pour retrouver un dossier par identifiant ou lister ceux d’une organisation. Son interface ne fournit pas la recherche par compte et son implémentation en mémoire sert aux tests.

Le fournisseur RH lie encore `Afree\Hr\Application\Attendance\EmployeeLookup` à `PendingEmployeeLookup`. Ce service renvoie toujours `null` et `false`, ce qui bloque le pointage réel. Une fois le dossier du personnel livré, le fournisseur RH devra lier le même contrat à l’implémentation qui interroge le stockage RH.

- `employeeIdForUser(int $userId, string $organizationId): ?string` retourne l’identifiant du dossier lié à ce compte dans l’organisation active, ou `null` si le lien y est absent. Le contrôleur retourne alors 403 et `hr.attendance.no_employee`.
- `existsInOrganization(string $employeeId, string $organizationId): bool` retourne vrai si ce dossier appartient à l’organisation active. Pour le pointage d’un tiers, un dossier absent ou rattaché à une autre organisation donne 404 et `hr.attendance.unknown_employee`.
- L’organisation provient du contexte authentifié du socle. Les recherches doivent filtrer sur l’organisation avant de retourner un dossier.

Le manifeste déclare `hr.attendance.read` pour l’état de la journée, `hr.attendance.write` pour l’arrivée et le départ, et `hr.attendance.correct` pour le pointage d’un tiers. Le tiers exige aussi le droit d’écriture pour accéder à l’arrivée ou au départ. Le catalogue d’installation du socle provisionne actuellement le droit d’accès au module. Il faut provisionner les codes métier et les attribuer aux rôles concernés lors de l’intégration. Le droit de correction exige déjà une attribution explicite. Tant qu’un code de lecture ou d’écriture n’est pas provisionné, le repli existant peut autoriser le titulaire du droit du module.

La recette HTTP de raccordement devra créer les dossiers au moyen du stockage RH réel et garder le binding du fournisseur. Vérifier l’arrivée, le départ et l’état de la journée d’un compte lié dans son organisation. Exercer aussi un compte sans lien, un compte lié seulement dans une autre organisation et le ciblage explicite d’un dossier tiers d’une autre organisation par un titulaire des droits requis. Vérifier l’absence d’écriture de pointage dans les cas refusés.
