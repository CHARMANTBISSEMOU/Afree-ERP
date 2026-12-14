<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Dto;

/**
 * Concepts POO / PHP utilisés :
 * - final readonly class : un objet de données qu'on ne peut ni étendre ni modifier après sa création.
 * - Promotion de propriétés du constructeur : les paramètres deviennent directement des propriétés publiques.
 * - Valeurs par défaut (= null, = false) : les champs facultatifs peuvent être omis à la création.
 *
 * Instantané d'un département, tel que les autres modules le voient.
 * Les autres modules ne reçoivent jamais l'entité du domaine, seulement ce résumé.
 */
final readonly class DepartmentSummary
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $description = null,
        public ?int $managerUserId = null,
        public bool $deleted = false,
    ) {}
}