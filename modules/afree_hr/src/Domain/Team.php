<?php

declare(strict_types=1);

namespace Afree\Hr\Domain;

use Afree\Hr\Domain\Exceptions\TeamRuleViolation;

/**
 * Concepts POO / PHP utilisés :
 * - Constructeur privé et méthodes statiques create() et restore() : on ne peut pas fabriquer
 *   une équipe invalide. create() applique les règles ; restore() reconstruit une équipe
 *   déjà enregistrée, dont les données ont déjà été validées.
 * - Promotion de propriétés du constructeur : les paramètres deviennent directement des propriétés.
 * - readonly : l'identifiant et l'organisation ne changent jamais après la création.
 *
 * Équipe d'un département (module afree_hr). Une équipe appartient toujours à un département.
 * Cette classe ne connaît ni la base de données ni Laravel : elle ne contient que les règles.
 * L'unicité du nom dans le département et l'existence du département se vérifient dans la couche Application.
 */
final class Team
{
    public const NAME_MAX_LENGTH = 150;

    private function __construct(
        private readonly string $id,
        private readonly string $organizationId,
        private string $departmentId,
        private string $name,
        private ?string $description,
        private ?int $leadUserId,
    ) {
    }

    public static function create(
        string $id,
        string $organizationId,
        string $departmentId,
        string $name,
        ?string $description = null,
        ?int $leadUserId = null,
    ): self {
        return new self(
            $id,
            $organizationId,
            self::cleanDepartmentId($departmentId),
            self::cleanName($name),
            self::cleanDescription($description),
            $leadUserId,
        );
    }

    /**
     * Reconstruit une équipe à partir de données déjà enregistrées.
     * Les règles ne sont pas rejouées : ce que la base contient a déjà été validé à la création.
     */
    public static function restore(
        string $id,
        string $organizationId,
        string $departmentId,
        string $name,
        ?string $description,
        ?int $leadUserId,
    ): self {
        return new self($id, $organizationId, $departmentId, $name, $description, $leadUserId);
    }

    public function rename(string $name): void
    {
        $this->name = self::cleanName($name);
    }

    public function describe(?string $description): void
    {
        $this->description = self::cleanDescription($description);
    }

    public function assignLead(?int $leadUserId): void
    {
        $this->leadUserId = $leadUserId;
    }

    public function moveToDepartment(string $departmentId): void
    {
        $this->departmentId = self::cleanDepartmentId($departmentId);
    }

    /**
     * Nom en minuscules, utilisé pour comparer deux noms sans tenir compte de la casse
     * (« Support » et « support » sont le même nom dans un département).
     */
    public function nameKey(): string
    {
        return mb_strtolower($this->name);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function organizationId(): string
    {
        return $this->organizationId;
    }

    public function departmentId(): string
    {
        return $this->departmentId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function leadUserId(): ?int
    {
        return $this->leadUserId;
    }

    private static function cleanDepartmentId(string $departmentId): string
    {
        $departmentId = trim($departmentId);

        if ($departmentId === '') {
            throw TeamRuleViolation::departmentRequired();
        }

        return $departmentId;
    }

    private static function cleanName(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            throw TeamRuleViolation::nameRequired();
        }

        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw TeamRuleViolation::nameTooLong(self::NAME_MAX_LENGTH);
        }

        return $name;
    }

    private static function cleanDescription(?string $description): ?string
    {
        $description = $description === null ? null : trim($description);

        return $description === '' ? null : $description;
    }
}