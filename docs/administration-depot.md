# Administration du dépôt

Ces réglages complètent les contrôles versionnés du dépôt. Ils doivent être configurés par un administrateur dans les paramètres GitHub du dépôt `CHARMANTBISSEMOU/Afree-ERP`.

## Protection de `main`

Dans les règles de branche ou le ruleset appliqué à `main`, activer :

- fusion uniquement par pull request ;
- au moins une approbation d’un propriétaire déclaré dans `.github/CODEOWNERS` ;
- résolution des conversations avant fusion ;
- contrôles obligatoires `Tests (SQLite)` et `Tests (PostgreSQL)` après leur première exécution réussie ;
- contrôle `Container configuration` pour valider Docker Compose et construire l’image PHP ;
- interdiction de supprimer la branche et de pousser par force ;
- aucune exemption administrateur pour les pushes directs, sauf procédure d’urgence documentée.

Le propriétaire du dépôt et son remplaçant sont désignés séparément. Les invitations GitHub doivent être envoyées aux comptes vérifiés et acceptées avant d’attribuer les rôles.

## Labels d’équipe

Créer au minimum les labels `bug`, `enhancement`, `integration-blocker`, `contract-change` et `security`. Les formulaires de tickets du dépôt utilisent `bug` et `enhancement` ; les labels d’intégration sont ajoutés par les mainteneurs lorsqu’ils classent un ticket.

## Limite de validation locale

Les workflows et modèles sont versionnés ici, mais les règles de branche, les rôles du dépôt et les labels sont des paramètres GitHub. Leur activation doit être vérifiée dans les paramètres du dépôt après fusion de ces fichiers.
