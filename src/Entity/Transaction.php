<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TransactionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TransactionRepository::class)]
#[ORM\Table(name: 'transactions')]
class Transaction
{
    public const TYPE_CREDIT_CARD = 'credit_card';
    public const TYPE_PIX = 'pix';
    public const TYPE_BOLETO = 'boleto';

    public const STATUS_CAPTURED = 'captured';
    public const STATUS_PENDING_PAYMENT = 'pending_payment';
    public const STATUS_AUTHORIZED_PENDING_CAPTURE = 'authorized_pending_capture';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_REFUNDED = 'refunded';
    public const STATUS_PARTIAL_REFUNDED = 'partial_refunded';
    public const STATUS_PENDING_REFUND = 'pending_refund';

    #[ORM\Id]
    #[ORM\Column(length: 32)]
    private string $id;

    #[ORM\ManyToOne(inversedBy: 'transactions')]
    #[ORM\JoinColumn(name: 'charge_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Charge $charge;

    #[ORM\Column(name: 'transaction_type', length: 24)]
    private string $transactionType;

    #[ORM\Column(length: 24)]
    private string $status;

    #[ORM\Column]
    private int $amount;

    #[ORM\Column]
    private bool $success = false;

    #[ORM\Column]
    private int $installments = 1;

    #[ORM\Column(name: 'statement_descriptor', length: 22, nullable: true)]
    private ?string $statementDescriptor = null;

    #[ORM\Column(name: 'operation_type', length: 24, nullable: true)]
    private ?string $operationType = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'card_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Card $card = null;

    #[ORM\Column(name: 'acquirer_name', length: 32, nullable: true)]
    private ?string $acquirerName = null;

    #[ORM\Column(name: 'acquirer_tid', length: 32, nullable: true)]
    private ?string $acquirerTid = null;

    #[ORM\Column(name: 'acquirer_nsu', length: 32, nullable: true)]
    private ?string $acquirerNsu = null;

    #[ORM\Column(name: 'acquirer_auth_code', length: 32, nullable: true)]
    private ?string $acquirerAuthCode = null;

    #[ORM\Column(name: 'acquirer_return_code', length: 32, nullable: true)]
    private ?string $acquirerReturnCode = null;

    #[ORM\Column(name: 'acquirer_message', length: 255, nullable: true)]
    private ?string $acquirerMessage = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $gatewayResponse = null;

    // --- Pix specific ---
    #[ORM\Column(name: 'qr_code', type: Types::TEXT, nullable: true)]
    private ?string $qrCode = null;

    #[ORM\Column(name: 'qr_code_url', type: Types::TEXT, nullable: true)]
    private ?string $qrCodeUrl = null;

    #[ORM\Column(name: 'expires_in', nullable: true)]
    private ?int $expiresIn = null;

    #[ORM\Column(name: 'additional_information', type: Types::JSON, nullable: true)]
    private ?array $additionalInformation = null;

    // --- Boleto specific ---
    #[ORM\Column(length: 60, nullable: true)]
    private ?string $line = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $url = null;

    #[ORM\Column(name: 'due_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dueAt = null;

    #[ORM\Column(nullable: true)]
    private ?string $instructions = null;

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

    public function getCharge(): Charge
    {
        return $this->charge;
    }

    public function setCharge(Charge $charge): static
    {
        $this->charge = $charge;

        return $this;
    }

    public function getTransactionType(): string
    {
        return $this->transactionType;
    }

    public function setTransactionType(string $transactionType): static
    {
        $this->transactionType = $transactionType;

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

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function setAmount(int $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function isSuccess(): bool
    {
        return $this->success;
    }

    public function setSuccess(bool $success): static
    {
        $this->success = $success;

        return $this;
    }

    public function getInstallments(): int
    {
        return $this->installments;
    }

    public function setInstallments(int $installments): static
    {
        $this->installments = $installments;

        return $this;
    }

    public function getStatementDescriptor(): ?string
    {
        return $this->statementDescriptor;
    }

    public function setStatementDescriptor(?string $statementDescriptor): static
    {
        $this->statementDescriptor = $statementDescriptor;

        return $this;
    }

    public function getOperationType(): ?string
    {
        return $this->operationType;
    }

    public function setOperationType(?string $operationType): static
    {
        $this->operationType = $operationType;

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

    public function getAcquirerName(): ?string
    {
        return $this->acquirerName;
    }

    public function setAcquirerName(?string $acquirerName): static
    {
        $this->acquirerName = $acquirerName;

        return $this;
    }

    public function getAcquirerTid(): ?string
    {
        return $this->acquirerTid;
    }

    public function setAcquirerTid(?string $acquirerTid): static
    {
        $this->acquirerTid = $acquirerTid;

        return $this;
    }

    public function getAcquirerNsu(): ?string
    {
        return $this->acquirerNsu;
    }

    public function setAcquirerNsu(?string $acquirerNsu): static
    {
        $this->acquirerNsu = $acquirerNsu;

        return $this;
    }

    public function getAcquirerAuthCode(): ?string
    {
        return $this->acquirerAuthCode;
    }

    public function setAcquirerAuthCode(?string $acquirerAuthCode): static
    {
        $this->acquirerAuthCode = $acquirerAuthCode;

        return $this;
    }

    public function getAcquirerReturnCode(): ?string
    {
        return $this->acquirerReturnCode;
    }

    public function setAcquirerReturnCode(?string $acquirerReturnCode): static
    {
        $this->acquirerReturnCode = $acquirerReturnCode;

        return $this;
    }

    public function getAcquirerMessage(): ?string
    {
        return $this->acquirerMessage;
    }

    public function setAcquirerMessage(?string $acquirerMessage): static
    {
        $this->acquirerMessage = $acquirerMessage;

        return $this;
    }

    public function getGatewayResponse(): ?array
    {
        return $this->gatewayResponse;
    }

    public function setGatewayResponse(?array $gatewayResponse): static
    {
        $this->gatewayResponse = $gatewayResponse;

        return $this;
    }

    public function getQrCode(): ?string
    {
        return $this->qrCode;
    }

    public function setQrCode(?string $qrCode): static
    {
        $this->qrCode = $qrCode;

        return $this;
    }

    public function getQrCodeUrl(): ?string
    {
        return $this->qrCodeUrl;
    }

    public function setQrCodeUrl(?string $qrCodeUrl): static
    {
        $this->qrCodeUrl = $qrCodeUrl;

        return $this;
    }

    public function getExpiresIn(): ?int
    {
        return $this->expiresIn;
    }

    public function setExpiresIn(?int $expiresIn): static
    {
        $this->expiresIn = $expiresIn;

        return $this;
    }

    public function getAdditionalInformation(): ?array
    {
        return $this->additionalInformation;
    }

    public function setAdditionalInformation(?array $additionalInformation): static
    {
        $this->additionalInformation = $additionalInformation;

        return $this;
    }

    public function getLine(): ?string
    {
        return $this->line;
    }

    public function setLine(?string $line): static
    {
        $this->line = $line;

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function getDueAt(): ?\DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function setDueAt(?\DateTimeImmutable $dueAt): static
    {
        $this->dueAt = $dueAt;

        return $this;
    }

    public function getInstructions(): ?string
    {
        return $this->instructions;
    }

    public function setInstructions(?string $instructions): static
    {
        $this->instructions = $instructions;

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
