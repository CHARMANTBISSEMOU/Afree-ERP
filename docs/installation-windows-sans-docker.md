docs/installation-windows-sans-docker.md << 'EOF'

\# Installer Afree-ERP sur Windows sans Docker



Ce guide permet de lancer l'application avec PHP et PostgreSQL installés directement sur Windows. Les commandes se tapent dans PowerShell.



\## 1. Installer PHP 8.4



```powershell

winget install PHP.PHP.8.4

```



Fermer puis rouvrir PowerShell, puis vérifier avec `php -v`.



\## 2. Configurer PHP (php.ini, extensions, certificats)



PHP n'a pas de `php.ini` par défaut. Ce bloc le crée et active les extensions nécessaires :



```powershell

$phpExe = Get-ChildItem "$env:LOCALAPPDATA\\Microsoft\\WinGet\\Packages","$env:ProgramFiles\\WinGet\\Packages" -Recurse -Filter php.exe -ErrorAction SilentlyContinue | Select-Object -First 1

$phpDir = $phpExe.DirectoryName

Copy-Item "$phpDir\\php.ini-development" "$phpDir\\php.ini" -Force

$ini = "$phpDir\\php.ini"

(Get-Content $ini) -replace '^;\\s\*extension\_dir = "ext"','extension\_dir = "ext"' | Set-Content $ini

foreach ($e in 'curl','fileinfo','intl','mbstring','openssl','pdo\_pgsql','pgsql','pdo\_sqlite','sqlite3','zip','bcmath') {

&#x20; (Get-Content $ini) -replace "^;\\s\*extension=$e\\s\*$","extension=$e" | Set-Content $ini

}

Invoke-WebRequest https://curl.se/ca/cacert.pem -OutFile "$phpDir\\cacert.pem"

Add-Content $ini "`ncurl.cainfo=`"$phpDir\\cacert.pem`"`nopenssl.cafile=`"$phpDir\\cacert.pem`""

php -m | findstr /i "pdo\_pgsql mbstring intl openssl curl zip"

```



La dernière commande doit afficher les six extensions.



\## 3. Installer Composer



L'identifiant `Composer.Composer` est introuvable dans winget sur certaines machines. Alternative :



```powershell

mkdir C:\\composer

Invoke-WebRequest https://getcomposer.org/download/latest-stable/composer.phar -OutFile C:\\composer\\composer.phar

Set-Content C:\\composer\\composer.bat '@php "%\~dp0composer.phar" %\*'

$p = \[Environment]::GetEnvironmentVariable("Path","User")

\[Environment]::SetEnvironmentVariable("Path", "$p;C:\\composer", "User")

```



Fermer puis rouvrir PowerShell, puis vérifier avec `composer -V`.



\## 4. Installer PostgreSQL 16



```powershell

winget install PostgreSQL.PostgreSQL.16 --source winget

```



Si le téléchargement est refusé (erreur 403), télécharger l'installateur dans le navigateur sur https://www.enterprisedb.com/downloads/postgres-postgresql-downloads (version 16, Windows x86-64). Noter le mot de passe de l'utilisateur `postgres`, garder le port 5432. Vérifier le service avec `Get-Service postgresql\*` : il doit être `Running`.



\## 5. Créer l'utilisateur et la base



```powershell

$env:PGPASSWORD = "MOT\_DE\_PASSE\_POSTGRES"

\& "C:\\Program Files\\PostgreSQL\\16\\bin\\psql.exe" -U postgres -h 127.0.0.1 -c "CREATE USER afree WITH PASSWORD 'MOT\_DE\_PASSE\_LOCAL' CREATEDB;"

\& "C:\\Program Files\\PostgreSQL\\16\\bin\\psql.exe" -U postgres -h 127.0.0.1 -c "CREATE DATABASE afree\_erp OWNER afree;"

```



\## 6. Préparer le projet



Dans le dossier du projet (celui qui contient `artisan`) :



```powershell

composer install

Copy-Item .env.example .env

(Get-Content .env) -replace '^APP\_DEBUG=.\*','APP\_DEBUG=true' -replace '^APP\_URL=.\*','APP\_URL=http://127.0.0.1:8000' -replace '^DB\_PORT=.\*','DB\_PORT=5432' -replace '^DB\_PASSWORD=.\*','DB\_PASSWORD=MOT\_DE\_PASSE\_LOCAL' | Set-Content .env

php artisan key:generate

```



Le port par défaut de `.env.example` (55432) est celui de Docker : avec un PostgreSQL local, utiliser 5432.



\## 7. Lancer



```powershell

php artisan afree:demarrer

```



Ouvrir http://127.0.0.1:8000/connexion et créer l'administrateur sur l'écran « Premier démarrage ».



Les jours suivants : `php artisan serve --host=127.0.0.1 --port=8000`.



\## Problèmes courants



\- `could not find driver` : l'extension `pdo\_pgsql` n'est pas activée (étape 2).

\- `password authentication failed` : `DB\_PASSWORD` ne correspond pas au mot de passe de l'étape 5.

\- `Connection refused` : le service PostgreSQL est arrêté ou le port de `.env` est faux.

\- `Could not open input file: artisan` : le terminal n'est pas dans le dossier du projet.

\- Après toute modification de `.env` : `php artisan config:clear`.

