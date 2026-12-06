<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PaymentLinkRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Payment link (checkout) — POST /core/v5/paymentlinks, ids look like
 * pl_XXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX. The hosted checkout is served
 * locally at /payment-links/{id}.
 */
#[ORM\Entity(repositoryClass: PaymentLinkRepository::class)]
#[ORM\Table(name: 'payment_links')]
class PaymentLink
{
    public const TYPE_ORDER = 'order';
    public const TYPE_SUBSCRIPTION = 'subscription';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_CANCELED = 'canceled';

    public const METHOD_CARD = 'credit_card';
    public const METHOD_PIX = 'pix';
    public const METHOD_BOLETO = 'boleto';
    public const ALL_METHODS = [self::METHOD_CARD, self::METHOD_PIX, self::METHOD_BOLETO];

    #[ORM\Id]
    #[ORM\Column(length: 40)]
    private string $id;

    #[ORM\Column]
    private string $type = self::TYPE_ORDER;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $name = null;

    /**
     * @var array<int, string> accepted payment methods
     */
    #[ORM\Column(name: 'accepted_payment_methods', type: Types::JSON)]
    private array $acceptedPaymentMethods = self::ALL_METHODS;

    /**
     * @var array<int, array{name?: string, description?: string, amount: int, quantity: int}>
     */
    #[ORM\Column(name: 'items', type: Types::JSON)]
    private array $items = [];

    #[ORM\Column(name: 'total_cost')]
    private int $totalCost = 0;

    #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(name: 'max_sessions', nullable: true)]
    private ?int $maxSessions = null;

    #[ORM\Column(name: 'max_paid_sessions', nullable: true)]
    private ?int $maxPaidSessions = null;

    #[ORM\Column(name: 'total_sessions')]
    private int $totalSessions = 0;

    #[ORM\Column(name: 'total_paid_sessions')]
    private int $totalPaidSessions = 0;

    #[ORM\Column(length: 16)]
    private string $status = self::STATUS_ACTIVE;

    #[ORM\Column(name: 'success_url', length: 255, nullable: true)]
    private ?string $successUrl = null;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $id)
    {
        $this->id = $id;
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getAcceptedPaymentMethods(): array
    {
        return $this->acceptedPaymentMethods;
    }

    public function setAcceptedPaymentMethods(array $acceptedPaymentMethods): static
    {
        $this->acceptedPaymentMethods = array_values($acceptedPaymentMethods);

        return $this;
    }

    public function isMethodAccepted(string $method): bool
    {
        return in_array($method, $this->acceptedPaymentMethods, true);
    }

    /**
     * @return array<int, array{name?: string, description?: string, amount: int, quantity: int}>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    public function setItems(array $items): static
    {
        $this->items = array_values($items);

        return $this;
    }

    public function getTotalCost(): int
    {
        return $this->totalCost;
    }

    public function recomputeTotalCost(): static
    {
        $total = 0;
        foreach ($this->items as $item) {
            $total += (int) $item['amount'] * max(1, (int) ($item['quantity'] ?? 1));
        }
        $this->totalCost = $total;

        return $this;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->expiresAt = $expiresAt;

        return $this;
    }

    public function isExpired(): bool
    {
        return $this->expiresAt !== null
            && $this->expiresAt <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getMaxSessions(): ?int
    {
        return $this->maxSessions;
    }

    public function setMaxSessions(?int $maxSessions): static
    {
        $this->maxSessions = $maxSessions;

        return $this;
    }

    public function getMaxPaidSessions(): ?int
    {
        return $this->maxPaidSessions;
    }

    public function setMaxPaidSessions(?int $maxPaidSessions): static
    {
        $this->maxPaidSessions = $maxPaidSessions;

        return $this;
    }

    public function incrementSessions(): static
    {
        $this->totalSessions++;

        return $this;
    }

    public function getTotalSessions(): int
    {
        return $this->totalSessions;
    }

    public function incrementPaidSessions(): static
    {
        $this->totalPaidSessions++;

        return $this;
    }

    public function getTotalPaidSessions(): int
    {
        return $this->totalPaidSessions;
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

    public function getSuccessUrl(): ?string
    {
        return $this->successUrl;
    }

    public function setSuccessUrl(?string $successUrl): static
    {
        $this->successUrl = $successUrl;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
