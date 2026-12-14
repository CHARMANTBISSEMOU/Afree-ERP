<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Services;

use Afree\Purchase\Contracts\Dto\StockReceiptItemInput;
use Afree\Purchase\Contracts\Dto\StockReceiptResult;

interface StockReceiver
{
    public function receive(string $organizationId, StockReceiptItemInput $input): StockReceiptResult;
}
