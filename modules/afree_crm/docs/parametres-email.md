# Paramètres CRM → E-mail

1. Ajouter côté déploiement un transport nommé du socle dans la configuration Laravel des e-mails. Utiliser un fournisseur API approuvé ou un relais SMTP approuvé, avec hôte et port fixés par le déploiement. Pour SMTP, utiliser la configuration structurée, avec schéma smtps ou schéma smtp et require_tls à true. La vérification du certificat doit rester active. Limiter les destinations réseau dans le déploiement.
2. Définir crm.email_profiles dans la configuration du déploiement, par exemple dans config/crm.php. Chaque clé est un identifiant stable de profil. Les entrées contiennent label (libellé public), mailer (nom du transport côté serveur) et senders (liste d'adresses d'expédition vérifiées, indexée par UUID d'organisation).
3. Appliquer les migrations et synchroniser les permissions par la commande afree:modules:permissions ou crm:permissions. Accorder crm.email_settings.manage aux administrateurs CRM concernés. Le droit d'accès au CRM reste nécessaire.
4. Dans Paramètres CRM → E-mail, choisir le profil et une adresse vérifiée pour celui-ci, puis saisir l'adresse de réponse si nécessaire. L'enregistrement vérifie l'autorisation du couple profil–adresse et le format de l'adresse de réponse.

L'interface enregistre uniquement l'identifiant du profil et les adresses. Les paramètres d'authentification du transport restent côté déploiement. Modifier une adresse ne change aucun secret. Configurer les profils de toutes les organisations concernées avant la reprise du planificateur, y compris pour les relances déjà programmées. Le contrôle de configuration s'effectue localement, sans joindre le fournisseur ni envoyer un message. Une relance arrivée à échéance utilise le profil courant de son organisation. Si le profil a été retiré ou invalidé, l'envoi échoue avec un message générique. Examiner les relances en échec avant toute nouvelle programmation.

## Recette avec une boîte de test

À effectuer sur un environnement isolé du trafic réel avec un seul profil autorisé et une boîte de test approuvée. Créer un prospect fictif portant cette adresse, programmer une relance et vérifier qu'elle est reçue une seule fois à l'échéance, avec l'expéditeur et l'adresse de réponse attendus. Vérifier l'absence de second envoi au rejeu, puis programmer et annuler une deuxième relance. Vérifier aussi le cas d'un profil retiré. Cette recette réelle reste à effectuer.

## Opposition et rejeu

Sur la fiche d’un prospect, un utilisateur ayant le droit de modifier la fiche peut enregistrer son opposition aux relances e-mail. Cela annule les relances encore programmées, empêche toute nouvelle programmation et bloque le traitement si l’opposition est enregistrée avant la remise au transport. Un message déjà pris en charge par le transport ne peut pas être rappelé. Lever l’opposition ne réactive pas les relances annulées.

Le formulaire conserve sa clé d’envoi lors d’un double clic. Via l’API, fournissez une `send_key` et réutilisez-la uniquement pour rejouer exactement la même demande : le rejeu renvoie la relance existante (200), et une demande différente avec la même clé est refusée (409). Une nouvelle programmation nécessite une nouvelle clé.
