# Matrice de livraison M1

| Tâche | Éléments présents dans le lot | Vérification restante |
|---|---|---|
| M1-01 | Modèles Employee, JobPosition, Contract; statuts et relations | Validation métier par l'équipe |
| M1-02 | Migrations réversibles, index tenant, unicités par organisation, FK internes | Exécuter migrate / rollback / migrate sur base vide |
| M1-03 | Factories et HrDemoSeeder fictifs | Exécuter le seeder sur une organisation de démo |
| M1-04 | API employés, FormRequest, permissions, sortie et réembauche | Exécuter tests HTTP avec le vrai socle et rôles configurés |
| M1-05 | Liste, recherche, filtres, pagination, fiche employé | Vérifier visuellement dans le navigateur |
| M1-06 | Liaison facultative à un membre actif de la même organisation; resolver M4 | Confirmer avec le groupe 1 si d'autres états de compte existent |
| M1-07 | Upload/téléchargement privé, permissions dédiées, journal technique | Tester un refus 403 et vérifier la trace en base |
| M1-08 | EmployeeQuery, EmployeeCreated, EmployeeTerminated après commit | Vérifier la consommation des contrats avec M5/M4 |
| M1-09 | Tests de résolution, dossier propre, adhésion désactivée et isolation tenant | Exécuter les tests; compléter les preuves d'intégration du vrai socle |
| M1-10 | README, ADR, OpenAPI, traductions fr/en et guide de soutenance | Relecture finale et répétition de démonstration |

## Contrôles exécutés dans l'environnement de préparation

- Syntaxe PHP : 39 fichiers du module passent `php -l`.
- `module.json` et `composer.json` : JSON valides.
- `ManifestValidator` du socle : aucune erreur de manifeste.
- `docs/openapi.yaml` : YAML analysable.

## Contrôles non exécutés ici

- `composer install`, PHPUnit/Laravel, tests HTTP et migrations réelles : le ZIP ne contient pas `vendor/`, Composer n'est pas installé dans l'environnement de préparation et PDO SQLite n'est pas disponible.
- Les validations d'intégration avec les rôles réellement provisionnés et l'état du module doivent être exécutées dans le clone local du groupe.

Ne pas considérer les éléments de cette seconde liste comme validés avant exécution dans le dépôt local.
