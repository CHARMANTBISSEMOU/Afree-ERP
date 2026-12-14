# Attribution des permissions de module

`php artisan afree:modules:permissions` enregistre les permissions déclarées dans les manifestes et les attribue au rôle `admin`. Cette commande ne peut pas deviner les droits métier à conserver pour les rôles existants.

Après son exécution, les codes fins déclarés sont appliqués dès qu'ils existent dans `base_permissions`. Ainsi, l'ancien droit `afree.modules.afree_partners.read` seul ne suffit plus à ouvrir la liste des clients. Il faut conserver le droit d'accès au module et attribuer les seuls droits métier nécessaires. Les fournisseurs et les clients ont des permissions distinctes ; lire les clients ne donne pas accès aux fournisseurs.

## Donner uniquement les droits requis

Les rôles sont partagés entre les organisations de la base. Remplacez `commercial_clients` et `crm_lecture` ci-dessous par les codes réels des rôles métier. Exécutez d'abord la synchronisation, puis ajoutez explicitement les droits nécessaires. Cet exemple conserve la lecture des clients et des prospects, sans accorder la lecture des fournisseurs :

```sql
BEGIN;

WITH grants(role_code, permission_code) AS (
    VALUES
        ('commercial_clients', 'afree.modules.afree_partners.read'),
        ('commercial_clients', 'partners.customer.read'),
        ('commercial_clients', 'afree.modules.afree_crm.read'),
        ('commercial_clients', 'crm.lead.read'),
        ('crm_lecture', 'afree.modules.afree_crm.read'),
        ('crm_lecture', 'crm.lead.read')
)
INSERT INTO base_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM grants g
JOIN base_roles r ON r.code = g.role_code
JOIN base_permissions p ON p.code = g.permission_code
ON CONFLICT (role_id, permission_id) DO NOTHING;

COMMIT;
```

N'ajoutez pas `partners.supplier.read` au rôle `commercial_clients` s'il ne doit consulter que les clients. N'accordez pas toutes les permissions `partners.*` à un rôle pour rétablir un seul accès. Les actions de création, modification et archivage sont aussi indépendantes et doivent être ajoutées uniquement si elles sont nécessaires. Les tables de permissions n'ont pas de portée organisationnelle : attribuer un droit à un rôle le donne aux membres de ce rôle dans toutes les organisations où il est utilisé.

## Vérification PostgreSQL

Le scénario `tests/Feature/SynchronizedModulePermissionsTest.php` vérifie les accès HTTP après la synchronisation : le rôle métier peut lire les clients et les prospects, reçoit 403 sur les fournisseurs, et un membre sans droit fin reçoit 403 sur les clients. Il s'exécute uniquement sur PostgreSQL. Configurez les variables `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD` vers une base de test dédiée, puis lancez :

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'pgsql'
php artisan test tests/Feature/SynchronizedModulePermissionsTest.php
```

Consignez dans la pull request la sortie réelle de cette commande et la révision testée. Une exécution sur SQLite ne constitue pas la vérification PostgreSQL demandée.
