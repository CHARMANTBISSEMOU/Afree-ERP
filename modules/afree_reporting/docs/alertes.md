# Alertes du Pilotage (lot « alertes »)

Ce lot détecte deux situations et enregistre une alerte, sans doublon.

| Règle | Code | Condition |
|---|---|---|
| Stock sous seuil | `low_stock` | disponible **strictement inférieur** au seuil (à égalité : pas d'alerte) |
| Facture en retard | `overdue_invoice` | solde > 0 et date du jour **après** l'échéance (plus un délai de grâce éventuel) |

## Déduplication
Une alerte est identifiée par `code de la règle : identifiant de la source` (par exemple `low_stock:prd-1`).
La table `reporting_alerts` a un index unique sur `(organization_id, dedup_key)` : un même événement reçu deux fois ne crée qu'une alerte.

## Tables
- `reporting_alert_rules` : réglages par organisation (seuil, délai de grâce, règle active).
- `reporting_alerts` : alertes créées (statut `open`, `acknowledged` ou `closed`).

## Structure
- `src/Domain/Alert` : règles pures (`LowStockRule`, `OverdueInvoiceRule`), `AlertCandidate`, interface `AlertRepository`.
- `src/Application/Alert/RaiseAlert.php` : cas d'usage qui enregistre l'alerte.
- `src/Infrastructure/Alert/DatabaseAlertRepository.php` : enregistrement en base.

## Limites actuelles
- Le socle n'a pas encore de moteur de notifications : les alertes sont enregistrées dans la base du module, l'envoi (courriel, écran) viendra plus tard.
- Une alerte déjà créée pour une source n'est pas recréée : la réouverture après résolution reste à prévoir.
- Les routes (`/notification-rules`) et les listeners d'événements ne sont pas encore écrits.

## Tests
`php artisan test modules\afree_reporting\tests\Unit`

## Événements attendus (à confirmer avec les groupes 4 et 8)
- Stocks (groupe 4) : événement « stock bas » avec organizationId, productId, nom du produit, quantité disponible, seuil.
- Facturation (groupe 8) : événement « facture émise ou en retard » avec organizationId, invoiceId, numéro, date d'échéance, solde, devise.
Les règles `LowStockRule` et `OverdueInvoiceRule` prennent déjà ces champs en paramètres : il restera à écrire les écouteurs (listeners) quand ces événements existeront.
