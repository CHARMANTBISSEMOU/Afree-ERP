# Afree-ERP — CRM

Module CRM : fiche prospect, coordonnées, actions de contact manuelles et conversion d’un prospect accepté en client. Le CRM gère les personnes et organisations intéressées avant leur conversion. La fiche client elle-même appartient au module Partenaires (Groupe 2) : le CRM ne garde que son identifiant.

## Fonctionnalités livrées

- Créer, consulter, modifier et lister des prospects.
- Enregistrer le nom, la personne de contact, l’e-mail, le téléphone, un numéro WhatsApp distinct, le besoin, l’origine, le responsable et l’état.
- Laisser les coordonnées vides, mais valider séparément chaque adresse et chaque numéro fourni.
- Retirer les séparateurs courants des numéros sans inventer d’indicatif de pays.
- Ouvrir le composeur avec `tel:`, un brouillon avec `mailto:` ou la conversation WhatsApp avec un numéro international E.164. Ces liens n’appellent et n’envoient rien automatiquement. Aucun texte WhatsApp n’est prérempli.
- Limiter chaque lecture et écriture à l’organisation active et aux permissions CRM.
- Créer et annuler la migration `crm_leads` sans toucher aux tables des autres modules.

Les opportunités, les activités et les e-mails programmés sont des tâches séparées.

## Conversion en client (`feat/m07/conversion-clients`)

Un prospect à l’état **Qualifié** (prospect accepté) peut être converti par un utilisateur qui a le droit `crm.lead.convert`. Le bouton « Convertir en client » apparaît sur sa fiche.

1. L’écran de conversion cherche d’abord, avec `PartnerSearch`, les clients actifs qui ressemblent au prospect (nom de l’organisation, personne de contact).
2. L’utilisateur choisit : **rattacher** une fiche proposée, ou **créer** un nouveau client (type et NIU facultatif). Aucune fusion automatique sur le nom.
3. La création passe uniquement par le contrat public `CustomerCommand::create()` de Partenaires. Le CRM transmet le nom, l’e-mail et le téléphone du prospect, l’utilisateur (`actorUserId`) et un `requestId` stable : `crm:prospect:<id du prospect>:conversion`.
4. Dans la même transaction, le prospect reçoit `converted_partner_id`, `converted_at`, `converted_by` et l’état `converted`. La ligne est verrouillée pendant la conversion.
5. L’événement `LeadConverted` (`crm.lead.converted`, version 1) part seulement après la validation de la transaction.
6. La fiche prospect affiche ensuite « Client associé » et le lien vers la fiche client de Partenaires (`partners.show`).

| Situation | Comportement |
|---|---|
| Prospect déjà converti | Le client déjà associé est renvoyé, Partenaires n’est pas rappelé. |
| Double clic, réessai, réponse perdue | Même `requestId` : Partenaires renvoie la même fiche, jamais un deuxième client. |
| NIU déjà utilisé par un client (`DuplicatePartner`) | Rien n’est rattaché. La fiche existante est montrée et l’utilisateur confirme le rattachement. |
| Client archivé (`PartnerArchived`) | Rien n’est rattaché. Le lien vers la fiche archivée est affiché ; la réactivation se fait dans Partenaires. |
| Client choisi introuvable ou d’une autre organisation | Refus (`customer_not_found`). |
| Données refusées par Partenaires | Refus (`invalid_data`), le prospect est à corriger. |
| Prospect non qualifié | Refus (`not_convertible`). |

L’historique CRM est conservé : la fiche prospect, son besoin, son contact et son origine ne sont ni effacés ni copiés. Un prospect converti reste « converti » même si sa fiche est modifiée ensuite.

API : `POST /api/v1/crm/leads/{id}/convert`, décrite dans `docs/openapi.yaml`. Réponses 201 (converti), 200 (déjà converti), 409 (archivé, NIU en double, non qualifié), 422 (client introuvable, données refusées), 403 (droit manquant), 404 (prospect d’une autre organisation). La réponse ne contient aucune coordonnée.

Points convenus ou à confirmer avec le Groupe 2 : format du `requestId`, `actorUserId` fourni par le CRM, recherche des candidats avant création, réactivation des clients archivés dans Partenaires uniquement.

## Installation locale

Le dépôt principal fournit Laravel 12 et charge ce module depuis son manifeste. Après `composer install`, configurez `.env` et PostgreSQL selon `docs/demarrage-socle.md`, puis exécutez :

```powershell
php artisan migrate
php artisan crm:permissions --role=admin
```

La commande attribue les permissions du CRM au rôle indiqué. Ajustez les rôles selon les droits à donner dans votre organisation. Aucun fichier `.env`, mot de passe ou jeu de données réel ne doit être partagé.

Ouvrez `http://127.0.0.1:8000/espace/afree_crm/prospects` avec une organisation active et le module CRM activé.

## Tests

Les tests du module utilisent l’environnement de test et les fournisseurs de modules du dépôt :

```powershell
$env:APP_ENV = 'testing'
php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_crm/tests
```

Pour la preuve avec le vrai module Partenaires (un seul client, rejeu sans doublon), activez aussi le pilote :

```powershell
$env:AFREE_ENABLE_PARTNERS_PILOT = 'true'
php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_crm/tests
```

Sans ce pilote, `LeadConversionWithPartnersTest` est ignoré et les autres tests utilisent les faux services fournis par Partenaires (`Afree\Partners\Testing`).

La suite couvre création, modification, liste, validation séparée, normalisation des numéros, liens de contact, contrôle d’accès par organisation, réversibilité des migrations, et pour la conversion : nouveau client, réutilisation d’un client existant, rejeu sans doublon, NIU en double, client archivé, candidats proposés sans fusion, droit `crm.lead.convert`, autre organisation, API et contrat de l’événement `LeadConverted`.

## Structure

- `module.json` et `composer.json` : identité, dépendances et chargement du module.
- `migrations/` : tables appartenant au CRM.
- `src/Application/Conversion/` : conversion d’un prospect en client (`ConvertLead`, `CustomerCandidates`).
- `src/Contracts/Events/` : événements publics du CRM (`LeadConverted`).
- `src/Http/` et `routes/` : contrôleurs, validation, pages web (`web.php`) et API (`api.php`).
- `docs/openapi.yaml` : description de l’API `/api/v1/crm`.
- `docs/contracts.md` : contrats PHP, événements et permissions publiés aux autres modules.
- `docs/recette.md` : scénarios de recette finale avec les Groupes 1 et 2.
- `src/Contracts/` : interfaces, DTO, exceptions et événements publics.
- `src/Infrastructure/Queries/` : implémentation des lectures publiques.
- `resources/views/` et `resources/lang/` : affichage et traductions.
- `tests/` : tests unitaires, fonctionnels, d’intégration et de contrat.

## Opportunités et activités

Écrans sous `/espace/afree_crm/opportunites` (aussi accessibles depuis la fiche d’un prospect).

- Étapes : nouvelle, qualifiée, proposition, négociation. Résultat : en cours, gagnée, perdue.
- Activités : appel, note, rendez-vous, relance manuelle, en historique daté (ajout seulement).
- Droits : `crm.opportunity.read`, `.create`, `.update` et `crm.activity.manage`.
- Marquer une opportunité gagnée ne crée pas de client. Aucun devis ni e-mail n’est émis.
- Tables : `crm_opportunities`, `crm_activities` (migrations réversibles).

## Contrats, API et intégration (`feat/m07/contrats-tests`)

- **Contrats publics** pour les autres modules, décrits dans `docs/contracts.md` :
  `OpportunityQuery` (lecture des opportunités par prospect, par client ou par identifiant) et
  `OpportunityOutcomeRecorder` (opportunité gagnée ou perdue, idempotent). Déclarés dans `module.json`.
- **Événements** `crm.lead.created`, `crm.lead.converted`, `crm.opportunity.won`, `crm.opportunity.lost`,
  émis après validation de la transaction, sans aucune coordonnée.
- **API** `/api/v1/crm` décrite dans `docs/openapi.yaml` : `GET /leads`, `GET /leads/{id}`,
  `POST /leads/{id}/convert`, `GET /opportunities?lead_id=|customer_id=`, `GET /opportunities/{id}`.
  Données acceptées, erreurs (401, 403, 404, 409, 422, 429) et permission de chaque route y sont précisées.
- **Vérifications automatiques** :
  - chaque page et route d'API exige son droit (403 sans lui) ;
  - une donnée d'une autre organisation répond 404, même avec tous les droits ;
  - module CRM désactivé : 404 partout ;
  - toutes les migrations `crm_*` s'annulent et se rejouent sans toucher aux autres tables ;
  - le manifeste, les classes d'événements, les permissions du `CrmGate` et l'OpenAPI restent alignés ;
  - la conversion sans doublon est prouvée avec le vrai module Partenaires (`LeadConversionWithPartnersTest`).
- **Recette finale** avec les Groupes 1 et 2 : liste des scénarios dans `docs/recette.md`.
- **Relances** : la tâche `feat/m07/relances-email` n'est pas encore livrée. Ses tests avec les vrais services
  du socle (e-mail, échéances) et l'événement `crm.activity.due` seront ajoutés avec elle.

