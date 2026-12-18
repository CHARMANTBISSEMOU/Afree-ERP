# Recette locale : du premier produit au stock initial

## Choix et valeur

| Proposition | Faisabilité | Bénéfice attendu |
| --- | --- | --- |
| Raccourcis fixes sur l’accueil | Écrans et droits déjà présents ; aucun nouvel écran métier | Ouvrir le bon formulaire sans connaître le nom du module |
| Produit → stock initial | Réutilise le Catalogue, son formulaire d’unité, et l’entrée de stock ; aucune migration | Évite de ressaisir ou de rechercher le produit, même s’il faut d’abord créer un entrepôt |
| Présentation animée des modules | Composant d’interface indépendant ; les accès restent fixes | Comprendre le rôle des modules ; bénéfice d’orientation, pas un prérequis pour travailler |

Aucun gain de temps n’est annoncé sans chronométrage. Le critère de réussite est concret : la personne sait quoi faire ensuite sans quitter le parcours ni sélectionner à nouveau son produit.

## Vérification dans Edge

Utiliser une entreprise de test. **La confirmation d’une entrée change réellement le stock de l’entreprise active.** Ne pas exécuter cette recette sur des stocks de travail.

1. Ouvrir **Accueil**, puis **Ajouter un produit**. Catalogue et Stocks doivent être activés et vos droits doivent permettre la création.
2. Saisir **Riz Dorf Super 5 kg**, référence **GUIDE-RIZ-5** (adapter si elle existe déjà). S’il manque une unité, cliquer sur **Ajouter une unité**, saisir **Sac** et **SAC** (si elles n’existent pas), puis vérifier que l’unité a été sélectionnée et que la saisie a été conservée.
3. Enregistrer. La fiche doit indiquer **Produit enregistré** et proposer **Enregistrer le stock initial**. À ce stade, aucun mouvement de stock n’existe.
4. Ouvrir le stock initial. Le produit et son unité sont affichés. Si aucun entrepôt n’est actif, créer **Dépôt Dorf Super**, code **DEPOT-DORF**, puis vérifier le retour sur la quantité du même produit.
5. Saisir **12** et cliquer sur **Confirmer le stock initial**. Le stock du produit, filtré sur l’entrepôt choisi, affiche **12**. Le motif est **Stock initial**. Sans quantité à saisir, revenir sans ajouter de stock.
6. Créer un service : la proposition de stock initial n’apparaît pas. Un utilisateur sans droit d’entrée ne voit pas le bouton.

## Tests livrés

- `tests/Feature/FirstProductStockJourneyTest.php` : parcours HTTP, validation, double envoi, droits, organisation et services.
- `tests/browser/first-product-stock.cjs` : parcours Chromium (bureau ou écran de 412 px) sur **une base jetable neuve**, jamais sur la base Recette. Il exige Playwright, Chromium et un Afree-ERP local déjà démarré en `127.0.0.1` sur cette base jetable. Paramètres : `ERP_URL`, `ERP_DISPOSABLE_DB=1` et, pour la disposition mobile, `ERP_MOBILE=1`.

Pour lancer uniquement les tests HTTP sous PowerShell depuis le dossier Recette, avec SQLite en mémoire :

```powershell
$env:APP_ENV = 'testing'
$env:APP_KEY = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = ''
$env:MAIL_MAILER = 'array'
php vendor/bin/phpunit --do-not-cache-result tests/Feature/FirstProductStockJourneyTest.php
```

Fermer ensuite le terminal de test pour ne pas réutiliser ses variables de session. Ces tests n’importent aucune donnée dans la base Recette.
