<<<<<<< HEAD
# Facturation

Le module consomme les contrats publics de Ventes et Partenaires. Une facture est créée uniquement pour une commande entièrement livrée, une seule fois par organisation et commande. Les lignes, montants, coordonnées et l'adresse de facturation sont copiés sur la facture pour préserver l'historique.

Après création, Facturation renvoie `BillingStatus::Invoiced` à Ventes via `OrderStatusUpdater` et publie `InvoiceIssued` après le commit. `InvoiceIssuer` et `InvoiceQuery` sont les interfaces publiques ; les événements sont dans `src/Contracts/Events`. Ventes doit fournir une implémentation de `OrderQuery` et `OrderStatusUpdater` pour activer le flux réel ; ces commandes et écrans ne sont pas encore implémentés dans le dépôt.
=======
# Afree Billing — factures

Le module `afree_billing` gère les brouillons de facture, leur émission et la consultation des factures émises. Les montants sont conservés en unités mineures entières. Une facture émise est immuable; une correction comptable doit passer par un avoir.

## Dépendances et intégration

- Requis : `afree_base`, `afree_partners`, `afree_sales`.
- Le profil émetteur est lu via le contrat public `Afree\Organisation\Contracts\Services\OrganizationProfileQuery` au moment de l’émission. Une fiche avec un nom officiel est nécessaire pour émettre une nouvelle facture. Le module ne lit pas les tables d’un autre module.
- L’accès est isolé par organisation et contrôlé par `billing.invoice.read`, `billing.invoice.create`, `billing.invoice.issue` et `billing.invoice.cancel`.
- Les routes web sont sous `/espace/afree_billing`; l’API versionnée sous `/api/v1/billing`.

## Flux disponible

1. Créer une facture brouillon manuelle depuis un client actif.
2. Émettre le brouillon : le numéro et les dates d’émission sont attribués par le service d’émission.
3. Consulter la facture et télécharger son PDF. Le PDF reprend le nom, l’adresse, l’identifiant fiscal, le courriel et le téléphone enregistrés à l’émission.
4. Annuler seulement un brouillon, avec motif. Une facture émise ne peut pas être modifiée ou annulée.

Chaque bon de livraison, même partiel, déclenche un brouillon distinct pour les seules quantités livrées. Rejouer le même bon dans une organisation ne crée pas de doublon. La livraison ne déclenche pas l’émission de la facture.

Pour une facture émise avant l’ajout de l’instantané, le PDF indique que l’identité de l’émetteur n’a pas été enregistrée. Il ne présente jamais les coordonnées actuelles comme des données historiques.

## Paiements et avoirs

- Les paiements manuels utilisent une clé d’idempotence, des unités monétaires entières et des imputations limitées au solde de factures émises.
- Un avoir émis est immuable, motivé, numéroté et idempotent. Son montant cumulé ne peut dépasser le montant TTC de la facture d’origine.
- Les avoirs réduisent le solde recouvrable; les paiements ne peuvent pas imputer le montant déjà compensé. Les factures entièrement compensées restent dans l’historique.
- Les événements `billing.credit_note.issued`, `billing.payment.received`, `billing.invoice.paid` et `billing.invoice.overdue` sont publiés après commit.

## Vérifications

Les tests de fonctionnalités, de contrats et d’intégration couvrent les factures, paiements, avoirs et soldes. Exécuter la suite dans l’environnement Laravel du dépôt avec `php artisan test` après installation des dépendances.
>>>>>>> 5b4d59a1336b11dae321c67a2854f5cb608df896
