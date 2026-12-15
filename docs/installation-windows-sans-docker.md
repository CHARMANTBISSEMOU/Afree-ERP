# Installer Afree-ERP sur Windows sans Docker

Ce guide lance l'application avec PHP et PostgreSQL installés directement sur Windows 10 ou 11. Toutes les commandes se tapent dans **PowerShell** (pas dans Git Bash, ni dans l'invite de commandes `cmd`).

Chaque bloc peut être copié tel quel. Les étapes sont conçues pour être relancées sans danger : elles **ne remplacent jamais** un fichier `.env` existant, une clé `APP_KEY` existante, un `php.ini` existant, ni un compte ou une base PostgreSQL existants.

## 1. Installer PHP 8.4

```powershell
winget install PHP.PHP.8.4
```

Fermer puis rouvrir PowerShell, puis vérifier :

```powershell
php -v
```

## 2. Configurer PHP (php.ini, extensions, certificats)

PHP n'a pas de `php.ini` par défaut. Ce bloc le crée seulement s'il manque, active les extensions nécessaires et ajoute les certificats HTTPS une seule fois :

```powershell
$phpExe = Get-ChildItem "$env:LOCALAPPDATA\Microsoft\WinGet\Packages","$env:ProgramFiles\WinGet\Packages" -Recurse -Filter php.exe -ErrorAction SilentlyContinue | Select-Object -First 1
if ($phpExe) {
  $phpDir = $phpExe.DirectoryName
  $ini = "$phpDir\php.ini"
  if (-not (Test-Path $ini)) { Copy-Item "$phpDir\php.ini-development" $ini }
  $contenu = Get-Content $ini
  $contenu = $contenu -replace '^;\s*extension_dir = "ext"','extension_dir = "ext"'
  foreach ($e in 'curl','fileinfo','intl','mbstring','openssl','pdo_pgsql','pgsql','pdo_sqlite','sqlite3','zip','bcmath') {
    $contenu = $contenu -replace "^;\s*extension=$e\s*$","extension=$e"
  }
  $contenu | Set-Content $ini
  $cacert = "$phpDir\cacert.pem"
  if (-not (Test-Path $cacert)) { Invoke-WebRequest https://curl.se/ca/cacert.pem -OutFile $cacert }
  if (-not (Select-String -Path $ini -Pattern '^curl\.cainfo' -Quiet)) {
    Add-Content $ini "`ncurl.cainfo=`"$cacert`"`nopenssl.cafile=`"$cacert`""
  }
  Write-Host "php.ini prêt : $ini"
} else {
  Write-Host "php.exe est introuvable : refaire l'étape 1."
}
```

Vérifier que les six extensions s'affichent :

```powershell
php -m | findstr /i "pdo_pgsql mbstring intl openssl curl zip"
```

## 3. Installer Composer

L'identifiant `Composer.Composer` est introuvable dans winget sur certaines machines. Ce bloc télécharge Composer directement :

```powershell
if (-not (Test-Path C:\composer\composer.phar)) {
  New-Item -ItemType Directory -Path C:\composer -Force | Out-Null
  Invoke-WebRequest https://getcomposer.org/download/latest-stable/composer.phar -OutFile C:\composer\composer.phar
}
Set-Content C:\composer\composer.bat '@php "%~dp0composer.phar" %*'
$p = [Environment]::GetEnvironmentVariable("Path","User")
if ($p -notlike "*C:\composer*") { [Environment]::SetEnvironmentVariable("Path", "$p;C:\composer", "User") }
```

Fermer puis rouvrir PowerShell, puis vérifier :

```powershell
composer -V
```

## 4. Installer PostgreSQL 16

```powershell
winget install PostgreSQL.PostgreSQL.16 --source winget
```

Si le téléchargement est refusé (erreur 403), télécharger l'installateur dans le navigateur : https://www.enterprisedb.com/downloads/postgres-postgresql-downloads (version 16, Windows x86-64). Pendant l'installation, noter le mot de passe de l'utilisateur `postgres` et garder le port 5432.

Vérifier que le service est démarré (`Running`) :

```powershell
Get-Service postgresql*
```

## 5. Créer le compte et la base PostgreSQL

Remplacer les valeurs entre guillemets. Utiliser uniquement des lettres et des chiffres dans les mots de passe (pas de `$`, `'` ni `"`).

```powershell
$PgAdminMdp    = "MOT_DE_PASSE_POSTGRES"
$DbNom         = "afree_erp"
$DbUtilisateur = "afree"
$DbMdp         = "MOT_DE_PASSE_LOCAL"

$psql = "C:\Program Files\PostgreSQL\16\bin\psql.exe"
$env:PGPASSWORD = $PgAdminMdp

$roleExiste = & $psql -U postgres -h 127.0.0.1 -tAc "SELECT 1 FROM pg_roles WHERE rolname='$DbUtilisateur'"
if (-not $roleExiste) {
  & $psql -U postgres -h 127.0.0.1 -c "CREATE USER $DbUtilisateur WITH PASSWORD '$DbMdp' CREATEDB;"
} else {
  Write-Host "Le compte $DbUtilisateur existe déjà : il est conservé, son mot de passe n'est pas modifié."
}

$baseExiste = & $psql -U postgres -h 127.0.0.1 -tAc "SELECT 1 FROM pg_database WHERE datname='$DbNom'"
if (-not $baseExiste) {
  & $psql -U postgres -h 127.0.0.1 -c "CREATE DATABASE $DbNom OWNER $DbUtilisateur;"
} else {
  Write-Host "La base $DbNom existe déjà : elle est conservée avec ses données."
}

Remove-Item Env:PGPASSWORD
```

Si le compte existait déjà, `$DbMdp` doit être son mot de passe actuel.

## 6. Préparer le projet

Se placer dans le dossier du projet (celui qui contient le fichier `artisan`), par exemple :

```powershell
cd "$env:USERPROFILE\Documents\Afree-ERP"
composer install
```

Créer `.env` **seulement s'il n'existe pas**. Reprendre les mêmes valeurs qu'à l'étape 5 :

```powershell
$DbNom         = "afree_erp"
$DbUtilisateur = "afree"
$DbMdp         = "MOT_DE_PASSE_LOCAL"

if (-not (Test-Path .env)) {
  Copy-Item .env.example .env
  $lignes = Get-Content .env
  $lignes = $lignes -replace '^APP_DEBUG=.*','APP_DEBUG=true'
  $lignes = $lignes -replace '^APP_URL=.*','APP_URL=http://127.0.0.1:8000'
  $lignes = $lignes -replace '^DB_PORT=.*','DB_PORT=5432'
  $lignes = $lignes -replace '^DB_DATABASE=.*',"DB_DATABASE=$DbNom"
  $lignes = $lignes -replace '^DB_USERNAME=.*',"DB_USERNAME=$DbUtilisateur"
  $lignes = $lignes -replace '^DB_PASSWORD=.*',"DB_PASSWORD=$DbMdp"
  $lignes | Set-Content .env
  Write-Host ".env créé."
} else {
  Write-Host ".env existe déjà : il n'est PAS modifié. Vérifier à la main DB_PORT=5432, DB_DATABASE, DB_USERNAME et DB_PASSWORD."
}
```

Le port par défaut de `.env.example` (55432) est celui de Docker : avec un PostgreSQL installé sur Windows, utiliser 5432.

Générer la clé de l'application **seulement si elle est vide**. Régénérer une clé existante rendrait illisibles les sessions et les données chiffrées :

```powershell
if (Select-String -Path .env -Pattern '^APP_KEY=\s*$' -Quiet) {
  php artisan key:generate
} else {
  Write-Host "APP_KEY est déjà définie : elle est conservée."
}
```

## 7. Lancer l'application

```powershell
php artisan afree:demarrer
```

La commande applique les migrations (une base existante garde ses données) puis démarre le serveur. Laisser la fenêtre ouverte et ouvrir http://127.0.0.1:8000/connexion.

Au premier lancement, l'écran « Premier démarrage » permet de créer l'entreprise et le compte administrateur. Ensuite, sur l'écran de connexion, saisir l'**adresse e-mail ou le nom d'utilisateur** du compte (pas le nom de l'entreprise) et son mot de passe.

Les jours suivants, depuis le dossier du projet :

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

## Problèmes courants

- `could not find driver` : l'extension `pdo_pgsql` n'est pas activée (étape 2).
- `password authentication failed` : `DB_PASSWORD` du fichier `.env` ne correspond pas au mot de passe du compte PostgreSQL (étape 5).
- `Connection refused` : le service PostgreSQL est arrêté, ou `DB_PORT` du fichier `.env` n'est pas 5432.
- `Cette commande est réservée à APP_ENV=local et DB_CONNECTION=pgsql` : le fichier `.env` n'existe pas encore (un clone neuf ne le contient pas) ou n'est pas celui du projet. Refaire l'étape 6, puis `php artisan config:clear`.
- `Could not open input file: artisan` : PowerShell n'est pas dans le dossier du projet.
- `php` ou `composer` n'est pas reconnu : fermer puis rouvrir PowerShell après l'installation.
- Après toute modification de `.env` : `php artisan config:clear`.
