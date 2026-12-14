<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Requests;

final class UpdateLeadRequest extends LeadRequest
{
    protected function permission(): string
    {
        return 'crm.lead.update';
    }
}
