# Organisation : adresse du siège

L’ouverture de la fiche ne demande pas de position et ne charge pas la carte. **Utiliser ma position** demande l’autorisation du navigateur (HTTPS ou localhost). **Choisir sur la carte** permet de sélectionner un autre point, sans activer la géolocalisation de l’appareil.

Le fond utilise les tuiles OpenStreetMap. Le serveur transmet à Photon uniquement la latitude et la longitude du point choisi, pas le compte ni le nom de l’entreprise. Configurez au besoin une instance Photon approuvée avec AFREE_PHOTON_REVERSE_URL. Vérifiez les coordonnées et l’adresse proposée avant d’enregistrer. Si la réponse ne contient pas une rue ou que Photon ne répond pas, le secours local retrouve le pays et certaines villes ; la rue reste à compléter. Rien n’est sauvegardé avant « Enregistrer la fiche ».

Leaflet 1.9.4 est fourni avec sa licence BSD-2-Clause dans public/vendor/leaflet/LICENSE. Les frontières de secours sont une version allégée des données Natural Earth 1:110m (domaine public) : https://www.naturalearthdata.com/about/terms-of-use/. Elles ne déterminent pas une adresse de rue.

## Contrat public pour les autres modules

Les autres modules ne lisent jamais la table `org_profils`. Ils injectent `Afree\Organisation\Contracts\Services\OrganizationProfileQuery` :
- `findByOrganization($organizationId)` renvoie un DTO immuable `OrganizationProfile` (léger, sans le binaire du logo), ou `null` si la fiche n’est pas encore initialisée ;
- `currencyFor($organizationId)` renvoie le code devise ISO 4217 ;
- `logoFor($organizationId)` renvoie un DTO immuable `OrganizationLogo` (`fileId`, `mimeType`, `bytes` et `dataUri()`), ou `null` si aucun logo valide n’est enregistré.

Exemple d’utilisation côté Facturation pour imprimer le logo sur un PDF :

```php
$logo = $profileQuery->logoFor($organizationId);
// Dans le gabarit PDF : @if($logo)<img src="{{ $logo->dataUri() }}" alt="Logo">@endif
```

Pour les tests unitaires des autres modules, utilisez la doublure `Afree\Organisation\Testing\InMemoryOrganizationProfileQuery` (`put()` et `putLogo()`).

## API et tests

- `GET /api/v1/org/profile` et `PUT /api/v1/org/profile` (documentés dans `docs/openapi.yaml`).
- Lancer les tests du module :

```powershell
php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_org/tests
```
