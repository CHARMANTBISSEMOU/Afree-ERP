<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Requests;

final class StoreLeadRequest extends LeadRequest
{
    protected function permission(): string
    {
        return 'crm.lead.create';
    }
}
