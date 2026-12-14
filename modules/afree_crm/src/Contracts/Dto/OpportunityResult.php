<?php

declare(strict_types=1);

namespace Afree\Crm\Contracts\Dto;

/** Issue d'une opportunité close. Une opportunité ouverte n'a pas de résultat (null). */
enum OpportunityResult: string
{
    case Won = 'won';
    case Lost = 'lost';
}
