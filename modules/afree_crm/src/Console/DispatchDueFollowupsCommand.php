<?php

declare(strict_types=1);

namespace Afree\Crm\Console;

use Afree\Crm\Application\Followups\DispatchDueFollowups;
use Illuminate\Console\Command;

final class DispatchDueFollowupsCommand extends Command
{
    protected $signature = 'crm:dispatch-followups {--organization= : Limiter le traitement à une organisation (UUID)}';

    protected $description = 'Envoyer les relances e-mail CRM arrivées à échéance.';

    public function handle(DispatchDueFollowups $dispatcher): int
    {
        $organization = $this->option('organization');
        $organizationId = is_string($organization) && trim($organization) !== '' ? trim($organization) : null;

        $counts = $dispatcher->handle($organizationId);
        $this->info(sprintf(
            'Relances traitées : %d envoyée(s), %d en échec, %d ignorée(s).',
            $counts['sent'],
            $counts['failed'],
            $counts['skipped'],
        ));

        return self::SUCCESS;
    }
}
