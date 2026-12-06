<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WebhookDeliveryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: WebhookDeliveryRepository::class)]
#[ORM\Table(name: 'webhook_deliveries', indexes: [
    new ORM\Index(name: 'idx_deliveries_due', columns: ['status', 'next_attempt_at']),
])]
class WebhookDelivery
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_FAILED = 'failed';

    public const MAX_ATTEMPTS = 5;

    #[ORM\Id]
    #[ORM\Column(length: 32)]
    private string $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'endpoint_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?WebhookEndpoint $endpoint = null;

    #[ORM\Column]
    private string $event;

    /**
     * Full envelope snapshot {id, type, created_at, data}.
     */
    #[ORM\Column(type: Types::JSON)]
    private array $payload = [];

    #[ORM\Column(name: 'entity_id', length: 32, nullable: true)]
    private ?string $entityId = null;

    #[ORM\Column(length: 16)]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column]
    private int $attempts = 0;

    #[ORM\Column(name: 'next_attempt_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $nextAttemptAt = null;

    #[ORM\Column(name: 'last_response_status', nullable: true)]
    private ?int $lastResponseStatus = null;

    #[ORM\Column(name: 'last_response_body', type: Types::TEXT, nullable: true)]
    private ?string $lastResponseBody = null;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'delivered_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deliveredAt = null;

    public function __construct(string $id)
    {
        $this->id = $id;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getEndpoint(): ?WebhookEndpoint
    {
        return $this->endpoint;
    }

    public function setEndpoint(?WebhookEndpoint $endpoint): static
    {
        $this->endpoint = $endpoint;

        return $this;
    }

    public function getEvent(): string
    {
        return $this->event;
    }

    public function setEvent(string $event): static
    {
        $this->event = $event;

        return $this;
    }

    public function getPayload(): array
    {
        return $this->payload;
    }

    public function setPayload(array $payload): static
    {
        $this->payload = $payload;

        return $this;
    }

    public function getEntityId(): ?string
    {
        return $this->entityId;
    }

    public function setEntityId(?string $entityId): static
    {
        $this->entityId = $entityId;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function incrementAttempts(): int
    {
        return ++$this->attempts;
    }

    public function setAttempts(int $attempts): static
    {
        $this->attempts = $attempts;

        return $this;
    }

    public function getNextAttemptAt(): ?\DateTimeImmutable
    {
        return $this->nextAttemptAt;
    }

    public function setNextAttemptAt(?\DateTimeImmutable $nextAttemptAt): static
    {
        $this->nextAttemptAt = $nextAttemptAt;

        return $this;
    }

    public function getLastResponseStatus(): ?int
    {
        return $this->lastResponseStatus;
    }

    public function setLastResponseStatus(?int $lastResponseStatus): static
    {
        $this->lastResponseStatus = $lastResponseStatus;

        return $this;
    }

    public function getLastResponseBody(): ?string
    {
        return $this->lastResponseBody;
    }

    public function setLastResponseBody(?string $lastResponseBody): static
    {
        $this->lastResponseBody = $lastResponseBody;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDeliveredAt(): ?\DateTimeImmutable
    {
        return $this->deliveredAt;
    }

    public function setDeliveredAt(?\DateTimeImmutable $deliveredAt): static
    {
        $this->deliveredAt = $deliveredAt;

        return $this;
    }
}
