<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Partner;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Qui agit, pour quelle organisation, et l'identifiant de corrélation de la requête.
 *
 * Concepts POO / PHP utilisés :
 * - Objet valeur / DTO : regroupe des données liées (organisation, utilisateur, corrélation) au lieu de passer trois paramètres séparés.
 * - Classe readonly (PHP 8.2) : toutes les propriétés sont readonly ; l'objet est immuable.
 * - Méthode de fabrique statique fromRequest() : construit l'objet à partir de la requête HTTP, sans que le constructeur dépende de HTTP.
 */
final readonly class Actor
{
    public function __construct(
        public string $organizationId,
        public int $userId,
        public string $correlationId,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $header = $request->header('X-Correlation-Id');

        return new self(
            (string) $request->attributes->get('organization_id'),
            (int) $request->user()->id,
            is_string($header) && Str::isUuid($header) ? strtolower($header) : (string) Str::uuid7(),
        );
    }
}
