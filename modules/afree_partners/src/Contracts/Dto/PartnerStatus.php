<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

enum PartnerStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
