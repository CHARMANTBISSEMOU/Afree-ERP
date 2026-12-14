# 0004 — Filtres de l'annuaire et API de lecture

- Statut : implémentation M2-C ; authentification API à confirmer avec le groupe 1 (K06)
- Périmètre : amélioration des listes Clients/Fournisseurs existantes et API REST en lecture seule

## Choix

- Les listes déjà fusionnées restent les écrans canoniques : `/espace/afree_partners/clients` et `/espace/afree_partners/fournisseurs`. Le travail C3 les enrichit sans créer une seconde page.
- Le service `PartnerListing` est le point de construction des filtres pour le navigateur et l'API. Il impose l'organisation et le rôle, puis applique statut, catégorie, recherche, tri et pagination.
- La recherche partielle, insensible à la casse, couvre le nom, nom commercial, référence, NIU, e-mail et téléphone. Les caractères `%`, `_` et `!` sont échappés pour rester littéraux.
- Les fiches actives sont affichées par défaut ; `active`, `archived` et `all` sont les choix explicites du filtre. Aucun enregistrement n'est supprimé.
- Le tri utilise une liste de colonnes autorisées, puis l'UUID comme second critère stable. La taille demandée est validée et plafonnée à 100.
- Le filtre de catégorie n'apparaît que lorsque la table interne `partners_categories` est installée et ne montre que les catégories actives de l'organisation courante.
- Les deux routes API réutilisent la même requête et la même `PartnerResource` que les autres fonctions partenaires. En attendant le mécanisme du socle (K06), elles utilisent la session web et l'organisation active. Une réponse Problem Details est utilisée pour les erreurs d'API.
- Les menus du socle et les liens Organisation déjà configurés gardent leurs URL. L'ADR 0003 couvre la priorité des routes partenaires sur l'aperçu générique.

## Interface API

| Méthode | URI | Permission |
| --- | --- | --- |
| GET | `/api/v1/partners/clients` | `partners.customer.read` |
| GET | `/api/v1/partners/fournisseurs` | `partners.supplier.read` |

Paramètres : `q` (120 caractères max), `status` (`active`, `archived`, `all`), `category_id` (UUID), `sort` (`name`, `reference`, `status`, `created_at`), `direction` (`asc`, `desc`), `page` (entier ≥ 1), `per_page` (1 à 100, défaut 15). La réponse est la collection paginée Laravel (`data`, `links`, `meta`) et utilise le contrat de ressource `PartnerResource`.

M2-E possède le livrable OpenAPI et doit reporter ces routes dans `openapi.yaml`.

## Coordination restant à confirmer

- K06 : le groupe 1 confirme le mécanisme d'authentification API prévu. Le code actuel garde les mêmes URI et ressource si le middleware doit être remplacé.
- K15 : vérifier avec le groupe 1 que les liens de la fiche Organisation vers Clients et Fournisseurs pointent toujours vers les bonnes URL après installation propre.

Les réponses de coordination ne sont pas présumées acquises.
