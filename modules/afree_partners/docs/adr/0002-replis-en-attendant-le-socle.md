# 0002 — Replis locaux en attendant les services du socle

- Statut : accepté (décisions autonomes D1 à D9, voir docs/decisions-autonomes.md)
- Décideur : M2-A

## Contexte

Au commit `0c15dec` de `main`, le socle ne charge pas encore les vrais modules (il lit seulement
`packages/afree-base/demo-catalog`), n'enregistre pas leurs permissions et ne fournit ni bus d'événements,
ni journal d'audit, ni numérotation, ni authentification d'API, ni intégration continue.

## Décision

| Besoin | Repli dans le module | Remplacé quand |
|---|---|---|
| Chargement du module (D1) | Autoload `Afree\Partners\` et `PartnersServiceProvider` ajoutés **localement** dans `composer.json` et `bootstrap/providers.php`, jamais commités | le groupe 1 charge `modules/*` |
| Tests du module (D2) | `php artisan test modules/afree_partners/tests` | `phpunit.xml` inclut `modules/*/tests` |
| Permissions `partners.*` (D3) | `Security/PartnersGate` : vrai code si présent, sinon permission du module `afree.modules.afree_partners.read` (réglage `partners.permissions_fallback`) ; commande `partners:permissions` pour créer les codes en local | le socle enregistre les permissions déclarées |
| Bus d’événements, audit, numérotation (D6 à D8) | Événements Laravel `ShouldDispatchAfterCommit` ; journal structuré sans donnée personnelle ; table `partners_sequences` | services du socle disponibles |
| Module actif | Middleware `EnsurePartnersActive` qui lit `ModuleLifecycle::entries()` | sans changement |

## Conséquences

- Aucune PR du module ne modifie un fichier hors de `modules/afree_partners/`.
- Désactiver le repli de permissions (`PARTNERS_PERMISSIONS_FALLBACK=false`) ne demande aucun autre
  changement de code.
