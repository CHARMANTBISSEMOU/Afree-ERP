@echo off
setlocal
cd /d "%~dp0" || goto :erreur
if exist "C:\wamp64\bin\php\php8.4.0\php.exe" set "PATH=C:\wamp64\bin\php\php8.4.0;%PATH%"
set "DB_CONNECTION=sqlite"
set "DB_DATABASE=%CD%\database\recette.sqlite"
set "DB_URL="
set "MAIL_MAILER=array"
if not exist "%DB_DATABASE%" (
    type nul >> "%DB_DATABASE%"
)
php artisan migrate --force --no-interaction
if errorlevel 1 goto :erreur
call "%~dp0demarrer.cmd"
if errorlevel 1 goto :erreur
exit /b 0
:erreur
echo Impossible de lancer la copie de recette. L'installation d'origine n'a pas ete modifiee.
pause
exit /b 1
