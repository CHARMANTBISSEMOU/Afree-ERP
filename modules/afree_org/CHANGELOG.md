# Changelog — `afree_org`

## 1.1.0 — 2026-12-13
- Ajout du contrat public de lecture `Afree\Organisation\Contracts\Services\OrganizationProfileQuery`, du DTO immuable `OrganizationProfile` et de `logoFor()` → `OrganizationLogo` (`bytes`, `mimeType`, `dataUri()`) pour l'impression PDF (Facturation, Ventes).
- Ajout de la doublure de test `Afree\Organisation\Testing\InMemoryOrganizationProfileQuery` pour les autres modules.
- Ajout des routes API protégées `GET /api/v1/org/profile` et `PUT /api/v1/org/profile` avec `UpdateOrganizationProfileRequest`.
- Ajout de la documentation `docs/openapi.yaml` et de la suite de tests `modules/afree_org/tests/`.

## 1.0.0 — 2026-12-12
- Fiche web Organisation (`org_profils`), sélection d'adresse sur carte, logo et événement `OrganizationProfileUpdated`.
