# Ventes (`afree_sales`)

Module 5 : devis, commandes clients et bons de livraison. État : **squelette, contrats et doublures** (temps 1). Aucun écran ni table métier pour l'instant.

## Pour les Membres 1 à 4

- Routes : votre bloc dans `routes/web.php` et `routes/api.php`. Traductions : votre fichier dans `resources/lang/{fr,en}`.
- Clients (groupe 2) : `Afree\Partners\Contracts\Services` (`CustomerQuery`, `PartnerSearch`). Nouveau document : `requireActive`. Faux : `Afree\Partners\Testing`.
- Articles, prix, taxes, unités (groupe 3) : `Afree\Catalog\Contracts\Services`. `PriceResolver::resolve(org, produit, quantité, date, ?client)` renvoie `?ApplicablePrice` (prix HT, taxe, TTC, taux, devise). Faux : `Afree\Catalog\Tests\CatalogContractDouble`.
- Stock (groupe 4, pas encore dans `main`) : `src/Application/Ports/StockReservationGateway`, **provisoire**. Faux : `tests/Doubles`. Rien n'est lié en production : afficher un blocage, jamais un faux succès.
- `QuoteQuery`, `OrderQuery`, `OrderStatusUpdater` : à implémenter par les Membres 1 et 2 et à lier dans le provider (demande au Membre 5).
- Facturation (`afree_billing`) lit les commandes avec `OrderQuery` et renvoie le statut `Invoiced` via `OrderStatusUpdater`. Elle ne facture qu'une commande entièrement livrée. Ventes publie `OrderDelivered` et `OrderCancelled` après commit.
- Montants, quantités et taux : chaînes décimales, jamais de float.
- Changer `src/Contracts`, `composer.json`, le provider ou la config : demander au Membre 5.

## Dépendances

`afree_base`, `afree_partners`, `afree_catalog`. Le module de stock sera ajouté quand il aura son `module.json`.

## Commandes

```bash
php artisan sales:permissions
APP_ENV=testing php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_sales/tests
```

## À compléter au temps 2

Transitions autorisées, opérations répétées, annulation d'une commande partiellement livrée (avec les Membres 2, 3 et 4), données fictives, tests d'intégration des scénarios 1 à 5.
