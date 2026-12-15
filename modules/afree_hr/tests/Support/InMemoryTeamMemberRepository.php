<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Support;

use Afree\Hr\Domain\TeamMemberRepository;

/**
 * Faux dépôt des membres, réservé aux tests : il range les liens équipe-utilisateur dans un tableau,
 * et il respecte l'organisation comme le ferait la vraie base.
 */
final class InMemoryTeamMemberRepository implements TeamMemberRepository
{
    /** @var array<string, array{organization: string, team: string, user: int, actor: ?int}> */
    private array $items = [];

    public function exists(string $organizationId, string $teamId, int $userId): bool
    {
        $item = $this->items[$this->key($teamId, $userId)] ?? null;

        return $item !== null && $item['organization'] === $organizationId;
    }

    public function add(string $organizationId, string $teamId, int $userId, ?int $actorUserId = null): void
    {
        $this->items[$this->key($teamId, $userId)] = [
            'organization' => $organizationId,
            'team' => $teamId,
            'user' => $userId,
            'actor' => $actorUserId,
        ];
    }

    public function remove(string $organizationId, string $teamId, int $userId): void
    {
        if ($this->exists($organizationId, $teamId, $userId)) {
            unset($this->items[$this->key($teamId, $userId)]);
        }
    }

    public function userIdsOf(string $organizationId, string $teamId): array
    {
        $ids = [];

        foreach ($this->items as $item) {
            if ($item['organization'] === $organizationId && $item['team'] === $teamId) {
                $ids[] = $item['user'];
            }
        }

        sort($ids);

        return $ids;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function actorOf(string $teamId, int $userId): ?int
    {
        return $this->items[$this->key($teamId, $userId)]['actor'] ?? null;
    }

    private function key(string $teamId, int $userId): string
    {
        return $teamId.':'.$userId;
    }
}