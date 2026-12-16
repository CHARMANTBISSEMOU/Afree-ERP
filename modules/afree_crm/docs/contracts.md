# Contrats publics du CRM (`afree_crm`)

Version des contrats : **1.2.0**. Les autres modules n'utilisent **que** ce qui est décrit ici :
les interfaces de `src/Contracts/Services`, les DTO de `src/Contracts/Dto`, les exceptions de
`src/Contracts/Exceptions` et les événements de `src/Contracts/Events`. Les tables `crm_*`, les
contrôleurs et les classes `Application` / `Infrastructure` restent internes.

Règles communes :

- **Organisation** : chaque méthode reçoit `organizationId`. Une donnée d'une autre organisation est
  « introuvable » (`null` ou `OpportunityNotFound`), jamais renvoyée.
- **Permissions** : les contrats ne vérifient pas les droits. Le module appelant doit vérifier les siens
  (même règle que `CustomerCommand` chez Partenaires).
- **Données personnelles** : aucun contrat ni événement ne transporte d'e-mail, de téléphone, de
  numéro WhatsApp, de nom de contact ou de besoin exprimé.
- **Transactions** : les écritures se font dans une transaction ; les événements partent après sa
  validation (`ShouldDispatchAfterCommit`).

## Services

Déclarés dans `module.json` (`services`) et liés dans `CrmServiceProvider`.

### `Afree\Crm\Contracts\Services\OpportunityQuery`

| Méthode | Retour | Erreurs |
|---|---|---|
| `findById(string $organizationId, string $id)` | `?OpportunitySummary` | — |
| `requireById(string $organizationId, string $id)` | `OpportunitySummary` | `OpportunityNotFound` |
| `forLead(string $organizationId, string $leadId)` | `list<OpportunitySummary>`, plus récentes d'abord | — |
| `forCustomer(string $organizationId, string $customerId)` | `list<OpportunitySummary>` des prospects convertis vers ce client Partenaires | — |

### `Afree\Crm\Contracts\Services\OpportunityOutcomeRecorder`

Pour un module qui connaît l'issue d'une affaire (par exemple Ventes quand un devis est signé ou refusé).

| Méthode | Effet | Erreurs |
|---|---|---|
| `recordWon(org, opportunityId, actorUserId, ?correlationId)` | Résultat `won`, `closed_at` = maintenant, émet `crm.opportunity.won` | `OpportunityNotFound`, `OpportunityAlreadyClosed` (déjà `lost`) |
| `recordLost(org, opportunityId, actorUserId, ?reason, ?correlationId)` | Résultat `lost`, motif (≤ 190 caractères) ajouté à l'historique comme note, émet `crm.opportunity.lost` | `OpportunityNotFound`, `OpportunityAlreadyClosed` (déjà `won`), `InvalidArgumentException` (motif trop long) |

- **Idempotent** : enregistrer le même résultat une deuxième fois ne modifie rien et n'émet aucun événement.
- Ne crée ni client, ni devis, ni facture. La conversion en client reste `POST /api/v1/crm/leads/{id}/convert`.
- La ligne est verrouillée pendant l'écriture : deux appels simultanés ne produisent qu'une clôture.

## DTO

### `OpportunitySummary`

| Champ | Type | Note |
|---|---|---|
| `id` | string (uuid) | |
| `leadId` | string (uuid) | prospect d'origine |
| `customerId` | ?string (uuid) | client Partenaires si le prospect est converti |
| `title` | string ≤ 190 | |
| `stage` | `new` \| `qualified` \| `proposal` \| `negotiation` | |
| `result` | ?`OpportunityResult` (`won` \| `lost`) | `null` = ouverte |
| `ownerUserId` | ?int | responsable |
| `nextActionOn` | ?string `Y-m-d` | |
| `closedAt` | ?string ISO 8601 UTC | |

## Exceptions

| Classe | Code stable | Données |
|---|---|---|
| `OpportunityNotFound` | `crm.opportunity.not_found` | `opportunityId` |
| `OpportunityAlreadyClosed` | `crm.opportunity.already_closed` | `opportunityId`, `currentResult` |

## Événements

Déclarés dans `module.json` (`events`). Champs communs : `eventId` (uuid v7), `event`, `version` (1),
`occurredAt` (ISO 8601 UTC), `organizationId`, `correlationId`, `actorUserId`.

| Nom | Classe | Émis quand | Champs propres |
|---|---|---|---|
| `crm.lead.created` | `LeadCreated` | un prospect est enregistré (écran) | `leadId`, `status`, `ownerUserId` |
| `crm.lead.converted` | `LeadConverted` | un prospect est rattaché à un client Partenaires | `leadId`, `customerId`, `reused` |
| `crm.opportunity.won` | `OpportunityWon` | le résultat passe à `won` (écran ou contrat) | `opportunityId`, `leadId`, `customerId` |
| `crm.opportunity.lost` | `OpportunityLost` | le résultat passe à `lost` (écran ou contrat) | `opportunityId`, `leadId`, `customerId` |

`crm.activity.due` (relance à échéance) est prévu par la fiche du Groupe 7 mais appartient à la tâche
`feat/m07/relances-email`, pas encore livrée : il n'est ni déclaré ni émis.

## Permissions

| Code | Donne accès à |
|---|---|
| `crm.lead.read` | liste et fiche des prospects, `GET /leads`, `GET /leads/{id}` |
| `crm.lead.create` | création d'un prospect |
| `crm.lead.update` | modification d'un prospect |
| `crm.lead.convert` | écran de conversion, `POST /leads/{id}/convert` |
| `crm.opportunity.read` | liste et fiche des opportunités, `GET /opportunities`, `GET /opportunities/{id}` |
| `crm.opportunity.create` | création d'une opportunité |
| `crm.opportunity.update` | modification d'une opportunité (dont son résultat) |
| `crm.activity.manage` | ajout d'une activité à l'historique |
| `crm.target.manage` | réservé (objectifs commerciaux, pas encore livré) |

`php artisan crm:permissions --role=admin` attribue ces droits à un rôle.

## Contrats utilisés (Partenaires)

| Contrat | Usage |
|---|---|
| `CustomerCommand::create` | création du client à la conversion, `requestId` = `crm:prospect:<id>:conversion` |
| `CustomerQuery::requireActive` | rattachement à un client existant choisi par l'utilisateur |
| `PartnerSearch::search` | clients ressemblants proposés avant création (aucune fusion sur le nom) |

## Compatibilité

Ajouter un champ à un DTO ou à un événement est compatible. Renommer ou retirer un champ, changer un
type ou le sens d'une méthode demande une nouvelle version (`version` 2 pour un événement) et l'accord
des modules consommateurs.

Sur la fiche d’un prospect converti, le lien vers la fiche client est proposé uniquement
si le contrat public `CustomerRecordAccess` de Partenaires autorise sa consultation dans
l’organisation active. Sans accès, l’historique de conversion reste visible, avec un
message qui invite à vérifier les droits dans Partenaires.
