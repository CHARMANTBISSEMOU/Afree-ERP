# Congés : prérequis d’intégration

La PR livre les cas d’usage internes de demande et de décision. Elle n’expose ni écran ni route Congés.

La décision utilise le dossier RH actif lié au compte de l’employé, son appartenance à une équipe et le responsable de cette même équipe dans l’organisation active. Sans tables Équipes, compte lié ou appartenance valide, elle refuse la décision. Elle ne remplace pas les permissions à appliquer au futur point d’entrée.

Intégrer le lot Équipes et départements, puis vérifier le parcours : demande personnelle depuis un compte salarié, approbation dans son équipe, refus d’accès hors équipe et solde inchangé après ce refus.