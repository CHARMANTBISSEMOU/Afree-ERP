# Ventes (`afree_sales`)

Module 5 : devis, commandes clients et bons de livraison.

## Parcours disponibles (écrans web, `/espace/afree_sales`)

| Écran | Actions | Droits |
|---|---|---|
| Devis | créer, modifier, envoyer, accepter, refuser | `sales.quote.read`, `create`, `update`, `send`, `accept`, `reject` |
| Commandes | convertir un devis accepté, consulter, valider | `sales.order.read`, `create`, `validate` |
| Livraisons | livrer en tout ou partie, consulter | `sales.order.read`, `sales.delivery.create` |

Chaque route exige aussi un module actif et le droit d’accès au module. Une fiche d’une autre entreprise est introuvable.

## Transitions

- Devis : brouillon → envoyé → accepté ou refusé. Un devis dépassant sa date de validité est expiré. La modification est refusée après acceptation.
- Commande : brouillon → validée → partiellement livrée → livrée.
- `cancelled` est prévu par la machine à états, mais **aucune action d’annulation n’est disponible**.

## Opérations répétées

- Accepter un devis déjà accepté ne change rien.
- Convertir deux fois le même devis renvoie la même commande.
- Valider une commande déjà validée ou livrée ne réserve rien de plus.
- Une livraison rejouée avec la même clé est reconnue ; la même clé avec d’autres données est refusée.

## Stock

La validation d’un article stockable exige le module `afree_inventory` actif. En cas de stock insuffisant, la commande reste en brouillon. Une ligne de service ne réserve rien.

## Dépendances

Obligatoires : `afree_base`, `afree_partners`, `afree_catalog`. Pour les articles stockables : `afree_inventory`.

## Installation et tests

```bash
php artisan sales:permissions
APP_ENV=testing php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_sales/tests
```

## Pas encore disponible

- Annulation d’une commande, libération du stock associée et événement `OrderCancelled`.
- API `/api/v1/sales` (les chemins de `docs/openapi.yaml` sont prévus, non codés).
- Implémentations de `QuoteQuery` et `OrderStatusUpdater`.
- Données fictives.
