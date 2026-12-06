<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ApiKeyRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ApiKeyRepository::class)]
#[ORM\Table(name: 'api_keys')]
class ApiKey
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, unique: true)]
    private ?string $key = null;

    #[ORM\Column(length: 120)]
    private string $label = 'default';

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'last_used_at', nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    /**
     * Simulation behavior overrides for this key: 'cards' => 'auto'|'decline'
     * (decline every card payment) and 'latency_ms' => int (artificial delay
     * on /core/v5 responses) — useful to exercise retry/refusal paths.
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $behaviors = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKey(): ?string
    {
        return $this->key;
    }

    public function setKey(string $key): static
    {
        $this->key = $key;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function getBehaviors(): ?array
    {
        return $this->behaviors;
    }

    public function setBehaviors(?array $behaviors): static
    {
        $this->behaviors = is_array($behaviors) ? $behaviors : null;

        return $this;
    }

    public function declinesAllCards(): bool
    {
        return ($this->behaviors['cards'] ?? null) === 'decline';
    }

    public function latencyMs(): int
    {
        $value = $this->behaviors['latency_ms'] ?? 0;

        return is_int($value) ? min(max($value, 0), 10_000) : 0;
    }

    public static function sanitizeBehaviors(mixed $input): ?array
    {
        if (!is_array($input) || $input === []) {
            return null;
        }

        $out = [];
        if (($input['cards'] ?? null) === 'decline') {
            $out['cards'] = 'decline';
        }
        if (isset($input['latency_ms']) && is_int($input['latency_ms']) && $input['latency_ms'] > 0) {
            $out['latency_ms'] = min($input['latency_ms'], 10_000);
        }

        return $out !== [] ? $out : null;
    }

    public function markUsed(): static
    {
        $this->lastUsedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $this;
    }
}
