# Afree-ERP · Ressources humaines (Groupe 9)

Ce squelette prépare le développement de RH. Il ne livre encore ni fiche employé, ni écran, ni migration métier. La carte RH du socle reste un aperçu.

## Installer le squelette dans un clone

1. Partez d'une copie à jour de main, sur votre branche dédiée au squelette. Le dossier extrait doit se retrouver exactement à l'emplacement modules/afree_hr/.
2. Suivez le guide de démarrage du socle dans docs/demarrage-socle.md pour les dépendances, la clé Laravel et la base locale. Ne copiez jamais la base d'un autre membre.
3. Lancez php artisan afree:modules:list : afree_hr doit apparaître. Lancez php artisan migrate lorsque vous ajoutez des migrations. Le socle charge déjà le provider depuis le manifeste ; ne modifiez ni le Composer racine, ni bootstrap/providers.php.
4. Après relecture et fusion du squelette par le groupe 1, chaque membre récupère main dans sa branche de travail, sans réécrire les commits déjà partagés.

## Répartition

- feat/m09/dossiers-personnel : dossiers employés, postes et liaison facultative à un compte existant.
- feat/m09/equipes-departements : tables hr_departments, hr_teams et, si nécessaire, hr_team_members ; responsables et affectations.
- feat/m09/conges : types, soldes, demandes et décisions.
- feat/m09/presences : arrivées, départs et historique.
- feat/m09/contrats-tests : interfaces publiques, documentation et validation.

RH dépend d'afree_base, pas d'afree_org. Les équipes et départements appartiennent à RH. Utilisez l'organisation active fournie par le socle, jamais un identifiant envoyé par le navigateur pour choisir à quelle organisation appartiennent les données. Gardez la connexion PostgreSQL commune, les tables hr_ et des données fictives en local.

Les groupes de routes prévus vérifient la connexion, l'organisation, le droit de lecture du module et son activation. Ils ne remplacent pas les droits métier : chaque action doit aussi vérifier ses permissions et le périmètre (organisation, équipe ou propre dossier). Ne déclarez dans le manifeste que les entrées qui fonctionnent réellement.

## Vérifier le squelette

Avec APP_ENV=testing dans le terminal et la clé Laravel générée, depuis la racine du dépôt :

    php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_hr/tests

Les contrôles du squelette vérifient le chargement du provider et le refus d'accès à un module inactif. Ajoutez des tests métier et complétez docs/openapi.yaml au fil des livraisons. Ne versionnez aucun fichier .env, identifiant, document RH ni export de base.
