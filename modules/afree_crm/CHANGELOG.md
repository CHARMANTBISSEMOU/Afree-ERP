# Journal des changements

## 1.3.0

- Relances e-mail programmées (`crm_scheduled_followups`), stockage UTC, confirmation explicite avant programmation et annulation atomique avant prise en charge.
- Commande planifiée `php artisan crm:dispatch-followups` (prise en charge atomique anti-doublon, contrôle de l'état et de l'e-mail du prospect avant émission, trace de transport et d'erreur sans exposer le contenu du message).
- Droits distincts `crm.followup.read`, `crm.followup.schedule`, `crm.followup.cancel`.
- Écrans web (`/espace/afree_crm/relances`) et API (`/api/v1/crm/followups`, `POST /leads/{id}/followups`, `POST /followups/{id}/cancel`) documentés dans `docs/openapi.yaml`.

## 1.2.0

- Contrats publics `OpportunityQuery` et `OpportunityOutcomeRecorder`, DTO `OpportunitySummary`, exceptions `OpportunityNotFound` et `OpportunityAlreadyClosed`.
- Événements `crm.lead.created`, `crm.opportunity.won` et `crm.opportunity.lost` (en plus de `crm.lead.converted`).
- API de lecture : `GET /api/v1/crm/leads`, `/leads/{id}`, `/opportunities`, `/opportunities/{id}`, sans coordonnées.
- `module.json` : services, événements et OpenAPI déclarés.
- Documentation `docs/contracts.md`, `docs/openapi.yaml` complétée, `docs/recette.md`.
- Tests de contrat, de sécurité par organisation et par rôle, et de réversibilité de toutes les migrations.

## Opportunités et activités

- Opportunités : prospect, étape, prochaine action, responsable, résultat.
- Historique daté des appels, notes, rendez-vous et relances manuelles.

## 1.1.0

- Conversion d’un prospect qualifié en client par le contrat `CustomerCommand` du module Partenaires.
- Choix entre un client existant proposé et la création d’un nouveau client ; aucune fusion sur le nom.
- `requestId` stable `crm:prospect:<id>:conversion` : un rejeu ne crée jamais de second client.
- Gestion des clients archivés et des NIU déjà utilisés, avec lien vers la fiche client.
- Colonnes `converted_at` et `converted_by` (migration réversible).
- Événement public `LeadConverted` émis après validation de la transaction.
- API `POST /api/v1/crm/leads/{id}/convert` et `docs/openapi.yaml`.

## 1.0.0

- Ajout de la fiche prospect : création, modification, consultation et liste.
- Validation indépendante de l’e-mail, du téléphone et du numéro WhatsApp.
- Ajout de liens de contact manuels qui ouvrent l’application choisie sans envoyer de message.
- Ajout de la migration réversible `crm_leads`.
