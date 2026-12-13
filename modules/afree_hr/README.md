# Afree-ERP — Ressources humaines (Groupe 9)

Module RH `afree_hr`, préfixe de tables `hr_`. Le périmètre est la gestion des dossiers du personnel, contrats, congés et présences, hors paie.

## Rôle M5 — contrats, tests et intégration

- Contrats publics: voir [docs/CONTRACTS.md](docs/CONTRACTS.md).
- DTO et événements versionnés: `src/Contracts/`.
- Fakes réservés aux tests: `tests/Contract/Fakes/`.
- Tests de contrat: `tests/Contract/`.
- Contrat OpenAPI commun: `docs/openapi.yaml`.

## Règles d'intégration

Les classes de `src/Contracts/` sont la seule surface publique du module. Les modèles Eloquent, repositories et tables restent internes. Les appels inter-modules passent par des interfaces/DTO; aucune lecture directe des tables d'un autre module.

L'organisation active vient du contexte authentifié d'afree_base, jamais d'un identifiant fourni par le navigateur. Chaque lecture/écriture RH doit être filtrée par organisation et, selon l'action, par équipe ou propre dossier. Les données sensibles (salaire, documents RH) doivent avoir des permissions spécifiques et un audit d'accès.

Les événements sont immuables, versionnés et publiés après commit. Les listeners doivent être idempotents.

## Dépendances à confirmer

La fiche d'architecture décrit une dépendance requise vers `afree_org` et les contrats `DepartmentQuery`, `UserDirectory`, plus les événements `UserDeactivated` et `DepartmentCreated`. Le dépôt actuel de `modules/afree_org` ne livre pas ces éléments. Le manifeste RH ne déclare donc pas encore cette dépendance: elle sera ajoutée après accord/livraison du Groupe 1. Ne pas créer d'interface fournisseur fictive.

## Tests

Dans un environnement disposant des dépendances Composer du dépôt:

```powershell
php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_hr/tests/Contract
```

Les tests d'intégration sur le vrai noyau, l'isolation par organisation et l'isolation par équipe restent bloqués par l'absence des contrats fournisseur afree_org et des implémentations/schémas RH livrés par M1-M4. Aucun faux noyau n'est utilisé pour les tests d'intégration.

## Contribution

Chaque membre travaille sur sa branche `feat/m09/*`. Les commits de ce module ne doivent modifier que `modules/afree_hr/`; aucune poussée directe sur `main`. Ne jamais versionner `.env`, exports SQL ou documents RH réels.
