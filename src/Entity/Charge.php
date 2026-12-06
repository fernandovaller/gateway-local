<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ChargeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ChargeRepository::class)]
#[ORM\Table(name: 'charges')]
class Charge
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_AUTHORIZED_PENDING_CAPTURE = 'authorized_pending_capture';
    public const STATUS_PARTIAL_REFUNDED = 'partial_refunded';
    public const STATUS_CHARGEDBACK = 'chargedback';

    #[ORM\Id]
    #[ORM\Column(length: 32)]
    private string $id;

    #[ORM\ManyToOne(inversedBy: 'charges')]
    #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\Column(length: 16)]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(length: 24)]
    private string $paymentMethod;

    #[ORM\Column]
    private int $amount;

    #[ORM\Column(name: 'paid_amount')]
    private int $paidAmount = 0;

    #[ORM\Column(name: 'canceled_amount')]
    private int $canceledAmount = 0;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'card_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Card $card = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $metadata = null;

    #[ORM\OneToMany(mappedBy: 'charge', targetEntity: Transaction::class, cascade: ['persist'])]
    private \Doctrine\Common\Collections\Collection $transactions;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'last_transaction_id', referencedColumnName: 'id', nullable: true)]
    private ?Transaction $lastTransaction = null;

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
        $this->transactions = new \Doctrine\Common\Collections\ArrayCollection();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function setOrder(Order $order): static
    {
        $this->order = $order;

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

    public function getPaymentMethod(): string
    {
        return $this->paymentMethod;
    }

    public function setPaymentMethod(string $paymentMethod): static
    {
        $this->paymentMethod = $paymentMethod;

        return $this;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function setAmount(int $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function getPaidAmount(): int
    {
        return $this->paidAmount;
    }

    public function setPaidAmount(int $paidAmount): static
    {
        $this->paidAmount = $paidAmount;

        return $this;
    }

    public function getCanceledAmount(): int
    {
        return $this->canceledAmount;
    }

    public function setCanceledAmount(int $canceledAmount): static
    {
        $this->canceledAmount = $canceledAmount;

        return $this;
    }

    public function getCard(): ?Card
    {
        return $this->card;
    }

    public function setCard(?Card $card): static
    {
        $this->card = $card;

        return $this;
    }

    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    public function setMetadata(?array $metadata): static
    {
        $this->metadata = $metadata;

        return $this;
    }

    public function getTransactions(): \Doctrine\Common\Collections\Collection
    {
        return $this->transactions;
    }

    public function getLastTransaction(): ?Transaction
    {
        return $this->lastTransaction;
    }

    public function addTransaction(Transaction $transaction): static
    {
        $this->transactions->add($transaction);
        $transaction->setCharge($this);
        $this->lastTransaction = $transaction;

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
