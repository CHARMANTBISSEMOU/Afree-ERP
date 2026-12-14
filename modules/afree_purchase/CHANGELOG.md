# Changelog

## 1.0.0 (non publié)

- Circuit d'approbation selon les règles de seuil (`purchase_approval_rules`) et interdiction systématique d'auto-approbation.
- Application et synchronisation des permissions `purchase.*`.
- Port `StockReceiver` avec gestion des réceptions partielles/complètes, idempotence au rejeu et rollback sur refus.
- Suite complète de tests `Unit`, `Feature` et `Contract` (incluant frontières inter-modules et isolation multi-organisation).
