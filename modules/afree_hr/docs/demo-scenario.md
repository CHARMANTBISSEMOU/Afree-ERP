# Scénario de démonstration M5 — RH

Ce scénario décrit la démonstration de contrats et intégration; il ne prétend pas que les écrans ou routes métier sont déjà implémentés.

1. Présenter le manifeste afree_hr et ses permissions déclaratives.
2. Présenter EmployeeQuery et EmployeeSummary comme frontière publique de lecture RH.
3. Montrer le test de contrat qui empêche de lire un employé d'une autre organisation.
4. Présenter LeaveCalendarQuery et le filtrage des congés approuvés sur une période.
5. Montrer les événements versionnés et rappeler leur publication afterCommit.
6. Ouvrir docs/openapi.yaml: enveloppe problem+json et opérations en attente des livraisons M1-M4.
7. Présenter la checklist d'intégration et les preuves attendues en PR.

Données: uniquement fictives. Ne pas utiliser de vrais dossiers RH.
