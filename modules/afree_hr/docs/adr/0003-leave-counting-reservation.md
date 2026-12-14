# ADR-0003 : comptage, réservation et approbation des congés

- Les jours sont comptés du lundi au vendredi uniquement.
- Une demande réserve les jours dès sa soumission.
- Une approbation transforme les jours réservés en jours consommés.
- Un refus restitue les jours réservés.
- Si le type de congé n'exige pas d'approbation, les jours sont débités à la soumission.
- Les chevauchements sont refusés entre demandes actives : `pending` ou `approved`.
- Les lignes de solde sont verrouillées avec `SELECT ... FOR UPDATE` dans une transaction.
- Toute seconde décision sur la même demande est refusée.
- Les changements sont écrits dans `hr_leave_request_history` dans la même transaction.
