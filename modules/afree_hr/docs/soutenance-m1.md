# Préparation de la soutenance M1

## Démonstration courte

1. Ouvrir `Personnel` dans l'organisation active.
2. Rechercher un matricule et filtrer les employés actifs/sortis et par poste.
3. Ouvrir une fiche et montrer son poste, son historique contractuel et les accès sensibles journalisés.
4. Présenter les endpoints API de création, modification, sortie et réembauche.
5. Déposer puis télécharger une pièce contractuelle avec le rôle autorisé; vérifier la trace dans `hr_sensitive_access_logs`.
6. Présenter l'intégration M4 : injecter `EmployeeAccountResolver` et résoudre l'employé depuis le compte authentifié et l'organisation active.

## Règle métier à expliquer

Le matricule est unique par organisation, pas globalement. La base impose `UNIQUE(organization_id, employee_number)` et chaque lecture/écriture filtre également par `organization_id`. Deux organisations peuvent donc employer le même matricule sans collision ni fuite de données.

## Test à expliquer

`EmployeeAccountResolverTest` vérifie qu'un compte ne résout que son dossier dans la bonne organisation et qu'une adhésion désactivée fait retourner `null` sans supprimer le dossier RH. Cette séparation conserve l'historique du personnel même quand l'accès au compte est retiré.

## Questions à préparer

- Pourquoi `user_id` est-il nullable ? Tous les employés n'ont pas nécessairement un compte Afree-ERP.
- Pourquoi aucune FK vers `base_users` ? Le compte appartient au socle; M1 évite une dépendance de schéma inter-module et valide l'adhésion active.
- Pourquoi les pièces sont-elles privées ? Les contrats contiennent des données sensibles; le téléchargement passe par une route authentifiée et autorisée.
- Quand les événements sont-ils publiés ? Après validation de la transaction métier.
