# Décisions prises en autonomie par le module Partenaires

- Rédigé par : M2-A (chef du module 2)
- Date : 12/12/2026
- Base : `main` au commit `0c15dec`
- Mise à jour : M2-E, 12/12/2026, base `main` au commit `ffbf9d8` (D1, D2 et `module.json`)

## Pourquoi ce document

Le groupe 2 n'attend pas les réponses du groupe 1 (socle) pour avancer. Chaque fois que le socle ne
fournit pas encore un service, nous avons pris une décision locale qui respecte trois règles :

1. **Rien hors de `modules/afree_partners/`.** Nous ne modifions ni le socle, ni un autre module.
2. **Un retrait simple.** Quand le socle fournira le service, il suffira d'enlever notre solution provisoire.
3. **Une décision écrite.** Chaque décision est notée ici. Les détails sont dans `docs/adr/`.

Le groupe 1 peut lire ce document et nous dire s'il veut une autre solution. Sans retour de sa part,
ces décisions s'appliquent.

## Décisions

| N° | Sujet | Ce que fait le socle aujourd'hui | Notre décision | Retrait prévu |
|---|---|---|---|---|
| D1 | Chargement du module | Il charge les modules de `modules/*` qui ont un `module.json` (`docs/raccordement-modules.md`) | Notre `module.json` déclare le module : plus aucune modification locale de `composer.json` ni de `bootstrap/providers.php`. L'option `AFREE_ENABLE_PARTNERS_PILOT` ne sert plus. | Fait |
| D2 | Lancer nos tests | `phpunit.xml` ne contient pas `modules/*/tests` ; `tests/bootstrap-modules.php` charge les modules | Avec `APP_ENV=testing` et `APP_LOCALE=fr` : `php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_partners/tests` | `phpunit.xml` inclut les modules |
| D3 | Permissions `partners.*` | Seule `afree.modules.afree_partners.read` est créée, à l'installation | `PartnersGate` : un code fin attribué compte ; tant qu'il n'existe pas en base, la permission du module suffit (réglage `PARTNERS_PERMISSIONS_FALLBACK`). La commande `php artisan partners:permissions --role=admin` crée les 10 codes en local. | Le socle enregistre les permissions déclarées |
| D4 | Adresses des écrans | Une route générique `/espace/{module}/{tab?}` sert les aperçus | Nos écrans sont sous `/espace/afree_partners/…`, aux mêmes adresses que les menus du socle. Nos routes, chargées dans `boot()`, passent avant la route générique (ADR 0003). | Aucun |
| D5 | Ordre des contrôles d'accès | Le socle répond 404 pour un module inactif | Membre de l'entreprise (sinon 403), puis module actif (sinon 404), puis permission du module (sinon 403), puis droit fin par rôle (sinon 403) | Aucun |
| D6 | Bus d'événements | Aucun | Événements Laravel `ShouldDispatchAfterCommit` : rien n'est émis si l'enregistrement est annulé | EventBus du socle |
| D7 | Journal d'audit | Aucun | Une ligne de journal par événement, avec identifiants techniques seulement (fiche, entreprise, utilisateur, corrélation) : **aucune donnée personnelle** | AuditLogger du socle |
| D8 | Numérotation | Aucune | Table `partners_sequences` : une ligne par entreprise, préfixe et année ; incrément atomique dans la transaction | SequenceGenerator du socle |
| D9 | API | Sanctum n'est pas installé | Mêmes adresses web, en JSON (`Accept: application/json`) avec session et CSRF ; erreurs `{code, message, errors}` | Authentification d'API du socle |
| D10 | Version | Les manifestes consommateurs exigent `afree_partners ^1.0` | Version 1.0.0 | Aucun |
| D11 | Qualité | Pas d'intégration continue | Avant chaque PR : tests sur SQLite **et** PostgreSQL, `vendor/bin/pint --test`, onglet « Contrôle PR » du classeur | Intégration continue du groupe 1 |
| D12 | Relecture | CODEOWNERS = 5 comptes du groupe 1 | M2-A valide lui-même les PR du module 2 avant de demander l'approbation CODEOWNERS | Aucun |

## Partage du travail dans le groupe 2

- **Événements et `DuplicatePartner` :** ils sont dans `src/Domain/Partner/` (dossier de M2-A), pas dans
  `src/Contracts/`, qui appartient à M2-E. M2-E décide s'il les promeut en contrats publics. Il suffit
  alors de déplacer les classes et de changer leur `namespace`.
- **`module.json` et contrat public :** créés par M2-E (tâche E1), dans `module.json`, `src/Contracts/` et `docs/contracts.md`.
- **Onglets de la fiche :** une vue Blade suffit pour qu'un onglet apparaisse, sans modifier le travail
  de M2-A. M2-B crée `resources/views/fiche/tabs/contacts.blade.php` et
  `resources/views/fiche/tabs/addresses.blade.php` ; M2-D crée
  `resources/views/fiche/alerts/duplicates.blade.php`. Chaque vue reçoit `$partner`.
- **Listes « clients » et « fournisseurs » :** tâche C2 de M2-C. Tant qu'elles n'existent pas, l'aperçu
  du socle les affiche.
- **Tables :** `partners_partners` est créée par la migration de A2. Les autres membres créent leurs
  tables dans `migrations/` sans clé étrangère vers une table hors du module.