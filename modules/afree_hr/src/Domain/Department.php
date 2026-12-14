<?php

declare(strict_types=1);

namespace Afree\Hr\Domain;

use Afree\Hr\Domain\Exceptions\DepartmentRuleViolation;
use DateTimeImmutable;

/**
 * Concepts POO / PHP utilisés :
 * - Constructeur privé et méthodes statiques create() et restore() : on ne peut pas fabriquer
 *   un département invalide. create() applique les règles ; restore() reconstruit un département
 *   déjà enregistré, dont les données ont déjà été validées.
 * - Promotion de propriétés du constructeur : les paramètres deviennent directement des propriétés.
 * - readonly : l'identifiant et l'organisation ne changent jamais après la création.
 * - Immutabilité de la date (DateTimeImmutable) : une date ne peut pas être modifiée par erreur.
 *
 * Département d'une entreprise (module afree_hr). Structure plate : pas de département parent.
 * Cette classe ne connaît ni la base de données ni Laravel : elle ne contient que les règles.
 * L'unicité du nom dans l'organisation se vérifie dans la couche Application.
 */
final class Department
{
    public const NAME_MAX_LENGTH = 150;

    private function __construct(
        private readonly string $id,
        private readonly string $organizationId,
        private string $name,
        private ?string $description,
        private ?int $managerUserId,
        private ?DateTimeImmutable $deletedAt,
    ) {
    }

    public static function create(
        string $id,
        string $organizationId,
        string $name,
        ?string $description = null,
        ?int $managerUserId = null,
    ): self {
        return new self(
            $id,
            $organizationId,
            self::cleanName($name),
            self::cleanDescription($description),
            $managerUserId,
            null,
        );
    }

    /**
     * Reconstruit un département à partir de données déjà enregistrées.
     * Les règles ne sont pas rejouées : ce que la base contient a déjà été validé à la création.
     */
    public static function restore(
        string $id,
        string $organizationId,
        string $name,
        ?string $description,
        ?int $managerUserId,
        ?DateTimeImmutable $deletedAt,
    ): self {
        return new self($id, $organizationId, $name, $description, $managerUserId, $deletedAt);
    }

    public function rename(string $name): void
    {
        $this->name = self::cleanName($name);
    }

    public function describe(?string $description): void
    {
        $this->description = self::cleanDescription($description);
    }

    public function assignManager(?int $managerUserId): void
    {
        $this->managerUserId = $managerUserId;
    }

    /**
     * Suppression logique : le département reste lisible, mais n'apparaît plus dans les listes de choix.
     */
    public function delete(DateTimeImmutable $at): void
    {
        if ($this->isDeleted()) {
            throw DepartmentRuleViolation::alreadyDeleted();
        }

        $this->deletedAt = $at;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    /**
     * Nom en minuscules, utilisé pour comparer deux noms sans tenir compte de la casse
     * (« Ventes » et « ventes » sont le même nom).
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

    public function name(): string
    {
        return $this->name;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function managerUserId(): ?int
    {
        return $this->managerUserId;
    }

    public function deletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    private static function cleanName(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            throw DepartmentRuleViolation::nameRequired();
        }

        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw DepartmentRuleViolation::nameTooLong(self::NAME_MAX_LENGTH);
        }

        return $name;
    }

    private static function cleanDescription(?string $description): ?string
    {
        $description = $description === null ? null : trim($description);

        return $description === '' ? null : $description;
    }
}