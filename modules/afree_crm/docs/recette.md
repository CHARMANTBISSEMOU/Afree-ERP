# Recette finale du CRM — avec les Groupes 1 et 2

À dérouler ensemble sur une base locale **fictive** (jamais de données réelles, ni de `.env` partagé),
avec le vrai module Partenaires (`AFREE_ENABLE_PARTNERS_PILOT=true`).

## Préparation

```powershell
git switch main
git pull --ff-only
composer install
php artisan migrate
php artisan crm:permissions --role=admin
$env:APP_ENV = 'testing'
$env:AFREE_ENABLE_PARTNERS_PILOT = 'true'
php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_crm/tests
php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_partners/tests
```

Résultat attendu : les deux suites passent, **aucun test ignoré** côté CRM (sinon le vrai module
Partenaires n'est pas chargé).

## Scénarios

| # | Scénario | Attendu | Avec | OK |
|---|---|---|---|---|
| 1 | Créer un prospect, le passer « Qualifié » | fiche visible, `crm.lead.created` émis | G7 | ☐ |
| 2 | Convertir en créant un client | **un seul** client dans Partenaires, lien affiché sur le prospect | G2 | ☐ |
| 3 | Rejouer la conversion (double clic, puis `POST /api/v1/crm/leads/{id}/convert`) | 200 `already_converted`, toujours un seul client | G2 | ☐ |
| 4 | Prospect au nom d'un client existant | client proposé, rien de fusionné tant que l'utilisateur n'a pas choisi | G2 | ☐ |
| 5 | NIU déjà utilisé | `duplicate_tax_id`, rattachement seulement après confirmation | G2 | ☐ |
| 6 | Client archivé | `archived`, lien vers la fiche, réactivation dans Partenaires | G2 | ☐ |
| 7 | Historique après conversion | besoin, contact, origine et opportunités du prospect intacts | G7 | ☐ |
| 8 | Utilisateur sans `crm.lead.convert` | bouton absent, 403 à l'écran et dans l'API | G1 | ☐ |
| 9 | Prospect ou opportunité d'une autre organisation | 404 partout (écran et API) | G1 | ☐ |
| 10 | Module CRM désactivé pour l'organisation | 403/404 sur toutes les routes CRM | G1 | ☐ |
| 11 | Opportunité gagnée puis rejouée par `OpportunityOutcomeRecorder` | un seul `crm.opportunity.won` | G7 | ☐ |
| 12 | Migrations : `php artisan migrate:rollback` puis `migrate` | tables `crm_*` supprimées puis recréées, aucune autre table touchée | G1 | ☐ |
| 13 | Manifeste : tests du socle `ModuleManifestsTest` | `modules/afree_crm/module.json` valide (services, events, permissions) | G1 | ☐ |
| 14 | Relances avec les vrais services du socle (e-mail, échéances) | **en attente** : tâche `feat/m07/relances-email` non livrée | G7 | ☐ |

## Comptes rendus

Noter pour chaque scénario la date, la personne du groupe présent et la capture ou le résultat de la
commande. Un écart bloque la fusion tant qu'il n'est pas corrigé ou accepté par le responsable.
