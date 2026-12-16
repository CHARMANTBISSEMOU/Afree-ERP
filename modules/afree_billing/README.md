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

L'export PDF utilise le logo actuellement enregistré dans la fiche Organisation,
en niveaux de gris. Ce logo est un élément de présentation et ne remplace
aucune des données légales et financières figées au moment de l'émission.

### Facture manuelle pour un client de passage

Dans **Nouvelle facture**, le choix **Client de passage** permet de facturer sans créer de fiche Partenaires. La facture émise est due le jour même et reprend cette désignation dans son PDF sans adresse ni identifiant fiscal du client. **Enregistrer un paiement** ouvre le règlement de cette facture : on peut payer tout ou partie, mais chaque paiement doit être intégralement imputé à cette seule facture. Un avoir reste possible après émission selon les droits habituels. Les clients nommés, réservations, livraisons et mouvements de stock ne sont pas modifiés par ce parcours.
