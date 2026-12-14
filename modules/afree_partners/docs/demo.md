# Scénario de démonstration — Module Partenaires (`afree_partners`)

Ce scénario est conçu pour être rejoué sur un clone propre et une base PostgreSQL neuve, avec uniquement des données fictives (thème **Papeterie du Centre**).

## 1. Préparation (base neuve)

```bash
php artisan migrate:fresh
php artisan afree:initialiser
php artisan partners:permissions --role=admin
```

Charger ensuite le jeu de démonstration du module (`modules/afree_partners/database/seeders/DemoSeeder.php`) :

```bash
php artisan tinker --execute="require base_path('modules/afree_partners/database/seeders/DemoSeeder.php'); (new \Afree\Partners\Database\Seeders\DemoSeeder())->run();"
```

Le seeder est **idempotent** et crée 4 tiers fictifs pour l'organisation active :
1. **École Les Acacias** — Client (`CLI-…`, NIU `M012345678901A`), 2 contacts (dont 1 principal), 2 adresses (facturation + livraison par défaut).
2. **Grossiste Papier Plus** — Fournisseur (`FRN-…`, NIU `M098765432101B`).
3. **Imprimerie du Littoral** — Fournisseur (`FRN-…`, NIU `M098765432102C`).
4. **Librairie-Grossiste du Centre** — Tiers mixte Client + Fournisseur (`CLI-…`, NIU `M055566677701D`).

## 2. Parcours de démonstration (5 minutes)

1. **Annuaires et recherche** :
   - Ouvrir `/espace/afree_partners/clients` : vérifier la présence de *École Les Acacias* et du tiers mixte *Librairie-Grossiste du Centre*.
   - Ouvrir `/espace/afree_partners/fournisseurs` : vérifier *Grossiste Papier Plus*, *Imprimerie du Littoral* et le tiers mixte.
2. **Fiche complète, contacts et adresses (critère §5.2)** :
   - Ouvrir la fiche de *École Les Acacias*.
   - Vérifier l'onglet **Contacts** (2 contacts dont 1 badge « Contact principal ») et l'onglet **Adresses** (1 adresse de facturation par défaut + 1 adresse de livraison par défaut).
   - Ajouter ou basculer un contact principal et montrer que l'ancien perd automatiquement le statut principal.
3. **Refus du doublon d'identifiant fiscal (critère §5.2)** :
   - Tenter de créer un nouveau client avec le NIU `m012345678901a` (minuscules + espaces) → refus immédiat (`409 partners.duplicate_tax_id`), compteur de référence intact.
4. **Archivage et réactivation (critère §5.2)** :
   - Archiver *Imprimerie du Littoral* → la fiche reste consultable, n'apparaît plus dans les listes de choix actives (`PartnerSearch`), puis la réactiver.
5. **Réglages (catégories et conditions de paiement)** :
   - Ouvrir `/espace/afree_partners/reglages` : vérifier les conditions par défaut (`COMPTANT`, `NET30`, `NET60`) et les catégories (`Écoles`, `Grossistes`).
6. **Sécurité et isolation** :
   - Vérifier qu'un utilisateur sans permission obtient `403`, un visiteur non connecté `401` sur l'API (`application/problem+json`), et une fiche d'une autre entreprise `404`.
