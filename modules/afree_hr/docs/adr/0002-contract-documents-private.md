# ADR 0002 — Documents contractuels privés

Les pièces sont stockées sur le disque privé Laravel (`local`), jamais dans `public/` et jamais exposées par URL permanente. Les routes de dépôt et de téléchargement vérifient les permissions spécifiques et l'organisation active. Chaque dépôt et téléchargement écrit une ligne technique dans `hr_sensitive_access_logs` (organisation, employé, contrat, acteur, action, IP, user-agent), sans copier le contenu du document dans le journal.
