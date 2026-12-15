<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('afree:telegram-connect {organisation}', function (): int {
    $org = \Illuminate\Support\Facades\DB::table('base_organizations')->where('key', $this->argument('organisation'))->value('id');
    if (!$org) {
        $this->error('Identifiant d’organisation inconnu.');
        return 1;
    }
    $settings = app(\Afree\Base\Identity\TelegramOrganizationSettings::class);
    $saved = $settings->read($org);
    if (!$saved) {
        $this->error('Enregistrez d’abord l’API dans Paramètres → E-mail et Telegram.');
        return 1;
    }
    $cfg = $settings->transport($org, $saved);
    $process = proc_open([$cfg['python'], base_path('scripts/telegram_invitation.py'), 'authorize'],
        [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes, base_path(), array_replace(getenv(), [
            'AFREE_TELEGRAM_API_ID' => $cfg['api_id'],
            'AFREE_TELEGRAM_API_HASH' => $cfg['api_hash'],
            'AFREE_TELEGRAM_SESSION' => $cfg['session'],
        ]));
    if (!is_resource($process)) {
        $this->error('Impossible de lancer Python pour connecter le compte.');
        return 1;
    }
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0 || !preg_match('/^AFREE_TELEGRAM_ACCOUNT_ID=([1-9][0-9]*)\r?$/m', $output, $match)) {
        $this->error('La connexion Telegram n’a pas abouti. Vérifiez les identifiants API et l’installation de Telethon.');
        return 1;
    }
    $updated = false;
    $settings->update($org, function (array $current) use ($saved, $match, &$updated): array {
        if (($current['api_id'] ?? null) === $saved['api_id'] && ($current['api_hash'] ?? null) === $saved['api_hash']) {
            $current['account_id'] = $match[1];
            $updated = true;
        }
        return $current;
    });
    if (!$updated) {
        $this->error('Les identifiants API ont changé. Relancez la connexion.');
        return 1;
    }
    $this->info('Compte dédié associé. Aucun message envoyé.');
    return 0;
})->purpose('Associer un compte Telegram utilisateur à une organisation');
