# Afree-ERP — CRM

Première livraison du module CRM : fiche prospect, coordonnées et actions de contact manuelles. Le CRM gère les personnes et organisations intéressées avant leur conversion en client. Il ne crée pas de client, ne prépare pas de devis et n’envoie pas d’e-mail dans cette tâche.

## Fonctionnalités livrées

- Créer, consulter, modifier et lister des prospects.
- Enregistrer le nom, la personne de contact, l’e-mail, le téléphone, un numéro WhatsApp distinct, le besoin, l’origine, le responsable et l’état.
- Laisser les coordonnées vides, mais valider séparément chaque adresse et chaque numéro fourni.
- Retirer les séparateurs courants des numéros sans inventer d’indicatif de pays.
- Ouvrir le composeur avec `tel:`, un brouillon avec `mailto:` ou la conversation WhatsApp avec un numéro international E.164. Ces liens n’appellent et n’envoient rien automatiquement. Aucun texte WhatsApp n’est prérempli.
- Limiter chaque lecture et écriture à l’organisation active et aux permissions CRM.
- Créer et annuler la migration `crm_leads` sans toucher aux tables des autres modules.

Les opportunités, les activités, la conversion en client et les e-mails programmés sont des tâches séparées. `converted_partner_id` est uniquement une référence nullable prévue dans la table ; cette livraison ne l’utilise pas.

## Installation locale

Le dépôt principal fournit Laravel 12 et charge ce module depuis son manifeste. Après `composer install`, configurez `.env` et PostgreSQL selon `docs/demarrage-socle.md`, puis exécutez :

```powershell
php artisan migrate
php artisan crm:permissions --role=admin
```

La commande attribue les permissions du CRM au rôle indiqué. Ajustez les rôles selon les droits à donner dans votre organisation. Aucun fichier `.env`, mot de passe ou jeu de données réel ne doit être partagé.

Ouvrez `http://127.0.0.1:8000/espace/afree_crm/prospects` avec une organisation active et le module CRM activé.

## Tests

Les tests du module utilisent l’environnement de test et les fournisseurs de modules du dépôt :

```powershell
$env:APP_ENV = 'testing'
php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_crm/tests
```

La suite couvre création, modification, liste, validation séparée, normalisation des numéros, liens de contact, contrôle d’accès par organisation et réversibilité de la migration.

## Structure

- `module.json` et `composer.json` : identité, dépendances et chargement du module.
- `migrations/` : tables appartenant au CRM.
- `src/Http/` et `routes/` : contrôleurs, validation et pages web.
- `resources/views/` et `resources/lang/` : affichage et traductions.
- `tests/` : scénarios fonctionnels et test de migration.
