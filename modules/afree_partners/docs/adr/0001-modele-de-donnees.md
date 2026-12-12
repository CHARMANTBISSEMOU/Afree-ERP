# 0001 — Modèle de données du module Partenaires

- Statut : accepté (réunion de lancement du groupe 2)
- Décideurs : M2-A (chef de module), M2-E (référent contrats)

## Contexte

Le cahier des charges (§5.2, §7) impose un registre unique des tiers : une même fiche peut être cliente,
fournisseur ou les deux. Ventes, Achats, CRM et Facturation dépendent de ce registre. Le modèle doit être
figé avant le premier code pour que les cinq membres travaillent sans se gêner.

## Décision

- Une seule table `partners_partners` porte les deux rôles (`is_customer`, `is_supplier`, au moins un vrai).
- Toutes les tables du module ont : clé primaire UUID v7 (`HasUuids`), `organization_id` (uuid, premier
  champ des index composés), `created_by` / `updated_by` (entiers : les comptes du socle ont des
  identifiants entiers), `created_at` / `updated_at`.
- Aucune clé étrangère vers une table d'un autre module ou du socle : une référence externe est une simple
  colonne d'identifiant (`organization_id`, `sales_rep_user_id`).
- `category_id` et `payment_term_id` sont créés sans contrainte par la tâche A2 ; M2-B ajoute les clés
  étrangères internes quand ses tables existent (tâche B4).
- Référence lisible `CLI-AAAA-NNNN` (client ou mixte) ou `FRN-AAAA-NNNN` (fournisseur seul), attribuée une
  fois et jamais modifiée, via la table `partners_sequences` (une ligne par organisation, préfixe et année).
- Unicité `(organization_id, reference)` et `(organization_id, tax_id)` ; un identifiant fiscal vide est
  stocké `NULL`, donc non soumis à l'unicité.
- Un partenaire n'est jamais supprimé : il est archivé (`status = archived`, `archived_at`).
- Les contraintes CHECK sont créées sur PostgreSQL seulement (SQLite refuse `ALTER TABLE … ADD CONSTRAINT`) ;
  la même règle est vérifiée dans le domaine et testée sur SQLite.

## Conséquences

- Les autres membres peuvent créer leurs tables (`partners_contacts`, `partners_addresses`…) dès que la
  migration de A2 est fusionnée.
- Les consommateurs lisent un partenaire archivé (anciens documents) mais doivent refuser de l'utiliser sur
  un nouveau document (`requireActive`, contrat de M2-E).
