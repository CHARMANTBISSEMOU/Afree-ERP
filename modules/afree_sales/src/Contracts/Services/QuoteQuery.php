<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Services;

use Afree\Sales\Contracts\Dto\QuoteData;
use Afree\Sales\Contracts\Exceptions\SalesException;

interface QuoteQuery
{
    /** @throws SalesException sales.not_found (y compris pour une autre entreprise) */
    public function find(string $organizationId, string $id): QuoteData;
}
