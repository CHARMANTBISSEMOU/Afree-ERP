# Invitations Telegram sans bot

L’administrateur sélectionne **Telegram** dans **Organisation → Inviter un utilisateur** et saisit un numéro international comme +237600000000 (exemple fictif). Afree-ERP envoie le lien et le code depuis un compte Telegram dédié. L’état de l’invitation et celui de l’envoi sont distincts : « Envoyé » signifie que Telegram a accepté le message, pas que le destinataire l’a lu. Les réglages de confidentialité et les limites Telegram peuvent empêcher un envoi. Aucun SMS n’est envoyé.

## Configuration depuis l’interface (désactivée par défaut)

Dans **Paramètres → E-mail et Telegram**, utilisez la section **Telegram : compte expéditeur, sans bot**. Renseignez l’API ID, l’API Hash et l’adresse HTTPS accessible aux membres. Cochez **Activer les invitations par Telegram**, puis enregistrez. Le secret est chiffré et ne s’affiche plus. Les paramètres sont propres à l’organisation active. En mode local le navigateur propose l’adresse du PC pour un essai sur ce même appareil. Elle n’est pas autorisée sur un déploiement public. Sans adresse, l’API peut être enregistrée si l’envoi est désactivé.

Une fois les dépendances Python installées (voir ci-dessous), associez le compte sur le même écran, sous **Compte expéditeur** : saisissez son numéro, cliquez sur **Demander le code Telegram**, puis saisissez le code reçu dans Telegram. Si la vérification en deux étapes est activée, Telegram demande aussi son mot de passe. L’application chiffre sa session de connexion. Le code et le mot de passe ne sont pas conservés. Utilisez uniquement une instance Afree-ERP de confiance. Cette opération ne nécessite ni terminal ni modification du fichier **.env**.

## Configuration serveur alternative via .env

Pour une installation qui gère déjà les secrets côté serveur, la méthode suivante reste disponible. Les paramètres saisis pour une organisation dans l’interface sont prioritaires.

1. Créez le compte dédié dans l’application officielle Telegram avec un numéro que vous contrôlez. Activez la vérification en deux étapes. Créez les identifiants de l’application sur https://my.telegram.org, dans **API development tools**.
2. Installez Python et ses dépendances dans un environnement virtuel sur le serveur de l’ERP : **python -m venv .venv** puis **[python de .venv] -m pip install -r scripts/requirements-telegram.txt**. Sous Windows, l’exécutable est **.venv\Scripts\python.exe**.
3. Avec le même utilisateur système que l’ERP, fournissez **AFREE_TELEGRAM_API_ID**, **AFREE_TELEGRAM_API_HASH** et **AFREE_TELEGRAM_SESSION** dans l’environnement de votre terminal (la commande Python ne lit pas le fichier .env). La dernière variable est le chemin absolu d’un fichier **.session**, hors du dossier public, accessible uniquement à cet utilisateur. Lancez **[python de .venv] scripts/telegram_invitation.py authorize**. Entrez le numéro du compte dédié et votre code de connexion directement dans le terminal. Notez uniquement l’identifiant **AFREE_TELEGRAM_ACCOUNT_ID** affiché après la connexion.
4. Configurez le fichier **.env** côté serveur :

~~~dotenv
AFREE_TELEGRAM_ENABLED=true
AFREE_INVITATION_PUBLIC_URL=https://erp.example.org
AFREE_TELEGRAM_PYTHON=/chemin/vers/.venv/bin/python
AFREE_TELEGRAM_API_ID=
AFREE_TELEGRAM_API_HASH=
AFREE_TELEGRAM_ACCOUNT_ID=
AFREE_TELEGRAM_SESSION=/chemin/prive/invitations.session
~~~

Remplacez l’URL d’exemple par l’adresse HTTPS réellement accessible au destinataire. **127.0.0.1 ne fonctionne pas pour un autre appareil.** L’intégration vérifie le format de l’adresse ; vérifiez son accessibilité depuis le réseau du destinataire. Appliquez **php artisan migrate** et rechargez la configuration (**php artisan config:clear** ou **php artisan config:cache** selon votre déploiement). Effectuez un premier essai avec un destinataire consentant.

Ne partagez ni le code de connexion, ni le secret API, ni le fichier de session en messagerie ou sur Git. Une copie de la session permet d’agir au nom du compte. En cas d’exposition, révoquez la session dans **Telegram → Paramètres → Appareils**. L’envoi ne s’exécute que pour une invitation Telegram créée par un administrateur ; aucun envoi de masse ni nouvelle tentative automatique n’est prévu. Si l’état est « Non confirmé », vérifiez d’abord le compte expéditeur avant de créer une autre invitation.
