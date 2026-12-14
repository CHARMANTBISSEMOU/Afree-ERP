<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Contact;

use Afree\Partners\Domain\Contact\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Sérialisation JSON stable d'un contact partenaire (tâche B2).
 *
 * @mixin Contact
 *
 * Concepts POO / PHP utilisés :
 * - Patron adaptateur (JsonResource) : expose uniquement les champs publics en snake_case, jamais deleted_at.
 * - Dates ISO 8601 UTC via toIso8601ZuluString().
 */
final class ContactResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'partner_id' => $this->partner_id,
            'full_name' => $this->full_name,
            'job_title' => $this->job_title,
            'email' => $this->email,
            'phone' => $this->phone,
            'is_primary' => $this->is_primary,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
