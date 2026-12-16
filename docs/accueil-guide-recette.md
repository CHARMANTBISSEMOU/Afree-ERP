# Accueil guidé : recette locale

## Choix et utilité

- **Priorité : les formulaires.** Trois raccourcis fixes ouvrent les vrais formulaires (produit, entrée de stock et devis), selon les extensions actives et les droits de la personne. Pour le stock, l’accueil rappelle l’ordre : créer la référence si besoin, puis enregistrer sa quantité. Cela évite de passer d’abord par la liste ou de connaître le nom du module.
- **Découverte : les parcours.** Un carrousel réutilise les liens existants et les illustrations des extensions. Il tourne toutes les trois secondes lorsqu’il est visible, s’arrête au survol puis reprend quand la souris quitte le bandeau ; le clavier suspend aussi le défilement tant que le focus reste dans le carrousel. « Tous les parcours » permet de tout consulter sans défilement. Le survol présente une aide après une seconde ; le même texte est accessible au toucher ou au clavier. La préférence système de réduction des animations désactive le défilement automatique.
- **Coût et limites.** Aucun nouveau module, champ en base ou service externe. Le guide vérifie les droits et l’activation des extensions avant d’afficher les liens. Les priorités suivent des situations concrètes, sans score ni estimation : voir [la recette du bloc de priorités](priorites-accueil.md).

## Essai manuel dans la copie Recette

1. À l’accueil, choisissez **Ajouter un produit**. Vérifiez que vous arrivez au formulaire « Nouveau produit ». Revenez à l’accueil et choisissez **Enregistrer une entrée de stock**, puis **Créer un devis**.
2. Descendez sur **Parcours de travail**, laissez défiler puis survolez une carte : elle reste en place et une courte explication apparaît. Utilisez les flèches, le bouton d’aide puis **Tous les parcours**.
3. Sur téléphone, ouvrez le menu seulement si vous en avez besoin. Dans les parcours, touchez **À quoi ça sert ?**. Activez la réduction des animations dans les réglages du système et rechargez : le passage manuel reste disponible, sans défilement automatique.
4. Connectez-vous avec un membre qui peut lire le catalogue mais ne peut pas créer de produit : le raccourci de création ne doit pas apparaître.

## Tests automatisés

- Serveur et droits : `php artisan test --filter=test_home_action_guide` ; les tests de parcours existants sont dans `tests/Feature/ModuleLifecycleTest.php`.
- Navigateur : `tests/browser/home-guide.cjs` (Playwright Chromium, **uniquement** sur une instance de test localhost avec une base temporaire vide). Lancer selon les variables indiquées dans l’en-tête. Le script crée un dossier de démo sur cette instance de test ; ne pas le pointer vers l’instance habituelle.
