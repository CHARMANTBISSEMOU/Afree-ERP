# 0003 — Adresses des écrans sous /espace/afree_partners

- Statut : accepté (décision autonome D4, voir docs/decisions-autonomes.md)
- Décideur : M2-A, avec M2-C (référent intégration)

## Contexte

Les menus du socle (`WorkspaceNavigation`) pointent déjà vers `/espace/afree_partners/clients`,
`/espace/afree_partners/fournisseurs` et `/espace/afree_partners/nouveau-client`. Ces adresses sont servies
aujourd'hui par la route générique d'aperçu `/espace/{module}/{tab?}`.

## Décision

- Les écrans du module sont servis sous `/espace/afree_partners/…`, avec les mêmes adresses que les menus.
- Le provider charge ses routes dans `boot()` : elles sont enregistrées avant celles de `routes/web.php`
  (chargées après le démarrage des providers) et ont donc priorité sur la route générique. Le socle fait déjà
  la même chose pour `/espace/afree_billing/factures/exemple-pdf`.
- Chaque route passe par : `web`, `auth`, `RequireActiveOrganization` (membre de l'entreprise, sinon 403),
  `EnsurePartnersActive` (module actif, sinon 404 comme le socle ; puis permission
  `afree.modules.afree_partners.read`, sinon 403), puis la permission fine (`PartnersGate`).
- Tant qu'un écran réel n'existe pas (par exemple la liste `clients`, tâche C2), l'adresse reste servie par
  l'aperçu du socle.

## Conséquences

- Aucun lien du socle n'a besoin de changer.
- Un test vérifie que nos routes ont bien priorité sur l'aperçu générique.
