# Checklist d'intégration — Groupe 9 / M5

À recopier dans la PR et à remplir à chaque journée d'intégration (fin S4, S5, S6).

## Avant intégration
- [ ] Branche de travail à jour depuis main; aucun push direct sur main.
- [ ] Diff limité à modules/afree_hr/.
- [ ] Contrats publics revus par M1, M2, M3 et M4; noms/DTO compatibles.
- [ ] Réponses écrites du Groupe 1 sur organisation active, compte connecté, annuaire des comptes et permissions.
- [ ] Contrats DepartmentQuery/UserDirectory et événements org disponibles, ou blocage documenté.
- [ ] Routes et permissions issues des livraisons M1-M4, sans déclarer de route inexistante.
- [ ] OpenAPI mis à jour à partir des endpoints réellement livrés.

## Tests et sécurité
- [ ] Tests unitaires et de contrat réussis.
- [ ] Tests d'intégration exécutés avec afree_base réel, pas un faux noyau.
- [ ] Deux organisations: aucune lecture/écriture croisée.
- [ ] Deux équipes d'une même organisation: portée équipe vérifiée pour les actions concernées.
- [ ] Chaque endpoint: nominal, erreur métier, 401, 403, autre organisation.
- [ ] Accès aux salaires/documents sensibles vérifié et audité.
- [ ] Migrations up/down vérifiées si des migrations ont été livrées.
- [ ] Aucun secret, export SQL ou document RH réel dans le diff.

## Preuves à joindre
- [ ] Résultat des tests avec commande et environnement.
- [ ] Capture(s) des parcours concernés.
- [ ] Revue d'au moins une PR d'un autre membre.
- [ ] Limites et anomalies connues documentées.
