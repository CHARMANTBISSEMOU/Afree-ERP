# Réglages des alertes et route `/notification-rules`

Chaque organisation peut régler ses deux règles d'alerte. Sans réglage enregistré, les valeurs par défaut s'appliquent.

| Règle | Code | Seuil | Délai de grâce | Par défaut |
|---|---|---|---|---|
| Stock sous seuil | `low_stock` | obligatoire, ≥ 0 (3 décimales) | non utilisé | seuil `10.000`, active |
| Facture en retard | `overdue_invoice` | non utilisé | 0 à 365 jours | délai `0`, active |

Une règle désactivée (`is_active = false`) ne crée aucune alerte.

## Tables
`reporting_alert_rules` : une ligne par organisation et par règle (`organization_id`, `code` uniques ensemble).

## Permissions
| Code | Droit |
|---|---|
| `reporting.alert.read` | lire les réglages |
| `reporting.rule.manage` | modifier les réglages |

Les créer et les attribuer à un rôle (en local, après la création du premier administrateur) :
`php artisan reporting:permissions` (option `--role=code_du_role`, `admin` par défaut).

## Route
Les routes sont servies dans le groupe « web » (session), sous `espace/afree_reporting`. Elles répondent en JSON. L'organisation courante est celle de la session.

| Méthode | Adresse | Droit | Rôle |
|---|---|---|---|
| GET | `/espace/afree_reporting/notification-rules` | `reporting.alert.read` | liste les deux règles (valeurs par défaut comprises) |
| PUT | `/espace/afree_reporting/notification-rules/{code}` | `reporting.rule.manage` | modifie une règle (30 appels par minute au maximum) |

### Exemple : lire
```json
{
  "data": [
    { "code": "low_stock", "threshold": "10.000", "grace_days": 0, "is_active": true, "is_default": true },
    { "code": "overdue_invoice", "threshold": null, "grace_days": 0, "is_active": true, "is_default": true }
  ]
}
```

### Exemple : modifier (les champs absents gardent leur valeur)
`PUT /espace/afree_reporting/notification-rules/low_stock`
```json
{ "threshold": 4, "is_active": true }
```
Réponse : `{ "data": { "code": "low_stock", "threshold": "4.000", "grace_days": 0, "is_active": true, "is_default": false } }`

### Erreurs
| Code HTTP | Cas |
|---|---|
| 401 | utilisateur non connecté |
| 403 | pas membre de l'organisation, ou permission manquante |
| 404 | code de règle inconnu |
| 422 | valeur invalide (seuil négatif ou non numérique, délai hors de 0 à 365, `is_active` non booléen) |

## Utilisation par les règles
Les cas d'usage `EvaluateLowStock` et `EvaluateOverdueInvoice` lisent le réglage de l'organisation (ou la valeur par défaut) puis appliquent la règle et enregistrent l'alerte sans doublon. Les écouteurs d'événements des modules Stocks et Facturation les appelleront.

## Tests
`php artisan test modules\afree_reporting\tests`. Les tests de la route couvrent : accès refusé sans connexion ou sans permission, autre organisation, valeurs par défaut, modification complète et partielle, valeurs invalides, code inconnu, isolation entre organisations.
