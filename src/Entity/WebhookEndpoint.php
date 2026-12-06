<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WebhookEndpointRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: WebhookEndpointRepository::class)]
#[ORM\Table(name: 'webhook_endpoints')]
class WebhookEndpoint
{
    #[ORM\Id]
    #[ORM\Column(length: 32)]
    private string $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'api_key_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?ApiKey $apiKey = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $url;

    /**
     * Subscribed event names; empty array receives every event.
     */
    #[ORM\Column(type: Types::JSON)]
    private array $events = [];

    #[ORM\Column]
    private bool $enabled = true;

    /**
     * Chaos simulation for this endpoint: 'fail' (record a synthetic 500),
     * 'timeout' (no response after chaos_seconds) or 'slow' (real delivery
     * after a delay) — exercises retry/backoff paths without a broken target.
     */
    #[ORM\Column(name: 'chaos_mode', length: 10)]
    private string $chaosMode = 'none';

    #[ORM\Column(name: 'chaos_seconds')]
    private int $chaosSeconds = 0;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $id)
    {
        $this->id = $id;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getApiKey(): ?ApiKey
    {
        return $this->apiKey;
    }

    public function setApiKey(?ApiKey $apiKey): static
    {
        $this->apiKey = $apiKey;

        return $this;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function getEvents(): array
    {
        return $this->events;
    }

    public function setEvents(array $events): static
    {
        $this->events = array_values($events);

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getChaosMode(): string
    {
        return $this->chaosMode;
    }

    public function setChaosMode(string $chaosMode): static
    {
        $this->chaosMode = in_array($chaosMode, ['none', 'fail', 'timeout', 'slow'], true) ? $chaosMode : 'none';

        return $this;
    }

    public function getChaosSeconds(): int
    {
        return $this->chaosSeconds;
    }

    public function setChaosSeconds(int $chaosSeconds): static
    {
        $this->chaosSeconds = max(0, min($chaosSeconds, 60));

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isSubscribedTo(string $event): bool
    {
        return $this->events === [] || in_array($event, $this->events, true);
    }
}
