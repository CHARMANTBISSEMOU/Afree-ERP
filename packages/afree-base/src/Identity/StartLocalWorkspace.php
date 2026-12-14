<?php

declare(strict_types=1);

namespace Afree\Base\Identity;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDOException;
use Symfony\Component\Process\Process;

final class StartLocalWorkspace extends Command
{
    protected $signature = 'afree:demarrer {--port=8000 : Port HTTP local} {--preparer-seulement : Ne pas lancer le serveur}';

    protected $description = 'Préparer la base PostgreSQL locale puis démarrer Afree-ERP.';

    public function handle(): int
    {
        if (!app()->isLocal() || config('database.default') !== 'pgsql') {
            $this->error('Cette commande est réservée à APP_ENV=local et DB_CONNECTION=pgsql.');
            return self::FAILURE;
        }
        $config = config('database.connections.pgsql');
        $database = $config['database'] ?? '';
        $host = $config['host'] ?? '';
        if (!empty($config['url']) || !is_string($host) || !in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || !is_string($database) || !preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $database)
            || in_array($database, ['postgres', 'template0', 'template1'], true)
            || !empty($config['read']) || !empty($config['write'])) {
            $this->error('Indiquez dans .env un serveur PostgreSQL local et un nom de base dédié (lettres minuscules, chiffres, _), sans DB_URL.');
            return self::FAILURE;
        }
        $port = filter_var($this->option('port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
        if ($port === false) {
            $this->error('Choisissez un port HTTP entre 1024 et 65535.');
            return self::FAILURE;
        }

        try {
            DB::connection('pgsql')->getPdo();
            $this->info('Base PostgreSQL existante : les données sont conservées.');
        } catch (PDOException) {
            DB::purge('pgsql');
            if (!$this->createIfMissing($config, $database)) {
                return self::FAILURE;
            }
        }

        try {
            if ($this->call('migrate', ['--database' => 'pgsql', '--no-interaction' => true]) !== self::SUCCESS) {
                $this->error('Les migrations n’ont pas abouti ; le serveur n’a pas été lancé.');
                return self::FAILURE;
            }
        } catch (PDOException) {
            $this->error('Impossible de préparer les tables. Vérifiez que le compte PostgreSQL peut écrire dans la base dédiée.');
            return self::FAILURE;
        }

        if ($this->option('preparer-seulement')) {
            return self::SUCCESS;
        }

        $this->info("Ouvrez http://127.0.0.1:$port/connexion et laissez le terminal ouvert.");
        $command = [PHP_BINARY];
        if ($ini = php_ini_loaded_file()) {
            array_push($command, '-c', $ini);
        }
        // The Laravel router lets PHP serve existing static files directly.
        $router = base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
        if (!is_file($router)) {
            $this->error('Le serveur Laravel est incomplet. Exécutez composer install, puis réessayez.');
            return self::FAILURE;
        }
        array_push($command, '-S', "127.0.0.1:$port", $router);
        $server = new Process($command, public_path(), null, null, null);
        return $server->run(fn ($type, $chunk) => $this->output->write($chunk));
    }

    private function createIfMissing(array $config, string $database): bool
    {
        $config['database'] = 'postgres';
        try {
            $pdo = DB::build($config)->getPdo();
            $exists = $pdo->prepare('select 1 from pg_database where datname = ?');
            $exists->execute([$database]);
            if ($exists->fetchColumn() !== false) {
                $this->error('La base existe, mais ce compte ne peut pas s’y connecter. Vérifiez DB_USERNAME, DB_PASSWORD et les droits.');
                return false;
            }

            // The identifier is strictly validated before interpolating it into this DDL statement.
            try {
                $pdo->exec('CREATE DATABASE "'.$database.'"');
            } catch (PDOException $exception) {
                if ((string) $exception->getCode() !== '42P04') {
                    throw $exception;
                }
            }
            $this->info('Base PostgreSQL créée ou déjà préparée par un autre lancement.');
            return true;
        } catch (PDOException $exception) {
            $this->error((string) $exception->getCode() === '42501'
                ? 'Le compte PostgreSQL ne peut pas créer de base. Utilisez un compte local autorisé (CREATEDB).'
                : 'Connexion à PostgreSQL impossible. Vérifiez que le serveur est démarré, ainsi que DB_HOST, DB_PORT et les identifiants de .env.');
            return false;
        }
    }
}
