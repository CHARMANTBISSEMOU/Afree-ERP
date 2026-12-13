<?php

declare(strict_types=1);

namespace Afree\Reporting;

use Afree\Reporting\Listeners\RecordPaymentReceived;
use Afree\Reporting\Testing\FakePaymentReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class ReportingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__).'/migrations');

        // À remplacer par le vrai événement de Facturation quand le groupe 8 l'aura publié.
        Event::listen(FakePaymentReceived::class, RecordPaymentReceived::class);
    }
}
