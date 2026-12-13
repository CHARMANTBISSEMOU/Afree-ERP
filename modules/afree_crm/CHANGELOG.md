# Journal des changements

## Non publié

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
