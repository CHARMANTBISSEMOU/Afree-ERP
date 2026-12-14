# Lot D — Rapports et exports (`afree_reporting`)

Responsable : **Ngono Meka Andy La Victoire** (Branche `feat/m10/rapports-exports`)

## Périmètre implémenté

1. **Deux rapports prédéfinis et filtrés** :
   - `sales` : **Rapport de ventes** (commandes validées sur la période, distinctes des brouillons et paiements).
   - `invoices_payments` : **Suivi des factures et paiements** (distinction stricte entre **facturé**, **encaissé** et **reste à payer** après avoirs ou annulations).
2. **Écrans web** (héritant de `afree::layouts.app`) :
   - `/espace/afree_reports/rapports` (et alias `/espace/afree_reporting/rapports`)
   - `/espace/afree_reports/rapports/{code}` avec filtres (`date_from`, `date_to`, `timezone`), devise, dernière mise à jour, état de la source (`0` vs `Données indisponibles`) et boutons d'export.
3. **API sous `/api/v1/reporting`** :
   - `POST /api/v1/reporting/reports/{code}/run` : exécute le rapport, stocke la trace technique dans `reporting_report_runs` et émet l'événement `ReportGenerated`.
   - `GET /api/v1/reporting/reports/{code}/export?format=csv|pdf` : exporte le rapport à la volée (`Cache-Control: no-store, private`) en réutilisant exactement le même filtre (`run_id` ou paramètres) et les mêmes droits.
4. **Sécurité & confidentialité** :
   - Permissions vérifiées côté serveur : `reporting.report.run` (exécution/affichage) et `reporting.export.run` (export).
   - Cloisonnement strict par `organization_id` (un `run_id` ou des données d'une autre entreprise ne sont jamais visibles ni exportables).
   - Protection CSV anti-formules tableur (`CsvFormulaSanitizer`) neutralisant `=`, `+`, `-`, `@`, `\t`, `\r`, `\n`.
   - Aucune lecture directe de table d'un autre module métier (`ReportDataSource` lit les projections `reporting_fact_*`. Sans projection, « Données indisponibles » s’affiche. Les chiffres de démonstration exigent `REPORTING_DATA_MODE=demo` et un environnement local ou de test).

## Lancer les tests du Lot D

```powershell
php artisan test modules/afree_reporting/tests
```

## Raccordement avec les autres lots

- **Lot B (`reporting_fact_*`)** : dès que les migrations des tables `reporting_fact_sales` et `reporting_fact_invoices` existent, `ReportDataSource` les interroge automatiquement.
- **Lot C (`module.json`, `openapi.yaml`)** : `docs/openapi-lot-d.yaml` contient les deux routes à assembler dans `docs/openapi.yaml` ; `src/Contracts/Events/ReportGenerated.php` peut être conservé tel quel comme contrat public.


## Données de production

Ventes : une commande réellement validée alimente la projection (même clé après rejeu). Facturation : le rapport sélectionne les factures à leur date d’émission, lit les imputations courantes via le contrat public et déduit les avoirs effectivement reçus. Les montants sont filtrés par devise, sans conversion ni addition de devises différentes. Ce rapport décrit le reste actuel des factures de la période, pas le solde historique à la fin de cette période.

Après activation, seule l’activité projetée dans Pilotage apparaît dans les listes : aucun historique antérieur n’est inventé ou rétroactivement importé. Un avoir reçu avant activation ne peut pas être reconstitué à partir des seuls événements ; le rapprochement historique reste à prévoir si nécessaire.

Le producteur Facturation détecte les échéances. Pilotage stocke le signal de retard une seule fois et réévalue chaque heure pour respecter le délai de grâce (nécessite le planificateur Laravel). Le règlement ou l’annulation clôture l’alerte au prochain passage. Aucun envoi réel de notification n’est effectué dans ce lot.
