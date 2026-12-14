# Contrats publics RH

Les contrats déjà livrés par Dossiers et Équipes, notamment EmployeeQuery, EmployeeAccountResolver et DepartmentQuery, restent inchangés.

LeaveCalendarQuery lit les congés approuvés d’une organisation qui chevauchent une période inclusive. Le filtre facultatif d’équipe utilise l’appartenance actuelle du compte lié au dossier RH. Sans filtre, le congé est retourné une seule fois et son teamId vaut null. Avec filtre, teamId identifie l’équipe demandée. L’appelant fournit le contexte fiable de l’organisation et doit avoir droit aux données qu’il affiche.

Ce contrat n’ajoute pas de route HTTP. Les DTO et le service public sont séparés des tables et des modèles RH.
