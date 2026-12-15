@echo off
setlocal
pushd "%~dp0" || exit /b 1

where.exe php >nul 2>&1
if errorlevel 1 (
    echo PHP est introuvable. Ajoutez PHP au PATH, puis relancez ce fichier. 1>&2
    goto :erreur
)

if not exist "vendor\autoload.php" (
    echo Dependances manquantes. Lancez composer install a la racine du projet. 1>&2
    goto :erreur
)

if not exist ".env" (
    echo Configuration .env manquante. Suivez le guide docs\demarrage-socle.md. 1>&2
    goto :erreur
)

rem Laravel doit recevoir un port non impose pour essayer les ports suivants.
set "SERVER_PORT=(null)"
echo Demarrage local. Ouvrez dans Edge le lien affiche ci-dessous.
php artisan serve --host=127.0.0.1 --tries=20
set "resultat=%errorlevel%"
if not "%resultat%"=="0" echo Le serveur n'a pas demarre. Consultez l'erreur ci-dessus. 1>&2
popd
exit /b %resultat%

:erreur
popd
exit /b 1
