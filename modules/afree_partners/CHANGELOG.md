# Changelog — Module Partenaires (`afree_partners`)

Toutes les évolutions notables du module Partenaires sont consignées ici.
Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le versionnement sémantique.

## [Unreleased]

### Ajouté
- **Contacts (B2, #88)** : table `partners_contacts`, index unique partiel pour un seul contact principal actif par tiers, onglet Contacts intégré sur la fiche partenaire, API `/api/v1/partners/{id}/contacts`, traductions `fr` / `en`.
- **Adresses (B3, #89)** : table `partners_addresses` (facturation / livraison), index unique partiel pour une adresse par défaut par type, contrôle ISO 2 lettres, cas d'usage `CreateAddress::createMany()` réutilisable en transaction, onglet Adresses sur la fiche, API `/api/v1/partners/{id}/addresses`.
- **Catégories et conditions de paiement (B4, #90)** : tables `partners_categories` et `partners_payment_terms`, clés étrangères internes depuis `partners_partners`, valeurs par défaut idempotentes (Comptant 0 j, 30 jours net, 60 jours net), écran `/espace/afree_partners/reglages`, API `/api/v1/partners/categories` et `/api/v1/partners/payment-terms`, partial `_champs_referentiels.blade.php`.
- **Responsable commercial optionnel (B5, #91)** : port `UserDirectoryGateway`, repli `NullUserDirectory` (champ masqué sans erreur si Organisation n'expose pas `UserDirectory`), cas d'usage `AssignSalesRep` et listener idempotent `UnassignDeactivatedSalesRep`.
- **Documentation et démonstration (B6, #92)** : `CHANGELOG.md`, `docs/demo.md`, `docs/maquettes-m2-b.md`, `database/seeders/DemoSeeder.php` (papeterie fictive) et mise à jour du `README.md`.

## [1.0.0] — 2026-12-13

### Ajouté
- **Squelette et fiche partenaire (A2–A5)** : `PartnersServiceProvider`, `PartnersGate`, `EnsurePartnersActive`, migrations `partners_partners` et `partners_sequences`, création, modification, archivage/réactivation, numérotation `CLI-AAAA-NNNN` / `FRN-AAAA-NNNN`, refus des doublons fiscaux (`409`), événements après validation (`Customer*` / `Supplier*`).
- **Listes, filtres et API de lecture (C2–C6)** : annuaires web `/espace/afree_partners/clients` et `/fournisseurs`, recherche insensible à la casse, filtres, tri, pagination, API `GET /api/v1/partners/clients` et `/fournisseurs`, réponses `application/problem+json`, test de cycle de vie complet.
- **Contrats publics et manifeste (E1–E6)** : `module.json`, contrats `CustomerQuery`, `SupplierQuery`, `PartnerSearch`, `PaymentTermQuery`, `CustomerCommand` (rejouable pour le CRM), DTO immuables, faux en mémoire `src/Testing/`, implémentations Eloquent, `docs/contracts.md` et `docs/openapi.yaml`.
