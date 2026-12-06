<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CardRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CardRepository::class)]
#[ORM\Table(name: 'cards')]
class Card
{
    public const BRAND_VISA = 'visa';
    public const BRAND_MASTER = 'master';
    public const BRAND_AMEX = 'amex';
    public const BRAND_ELO = 'elo';
    public const BRAND_DINERS = 'diners';
    public const BRAND_JCB = 'jcb';
    public const BRAND_DISCOVER = 'discover';

    #[ORM\Id]
    #[ORM\Column(length: 32)]
    private string $id;

    #[ORM\ManyToOne(inversedBy: 'cards')]
    #[ORM\JoinColumn(name: 'customer_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Customer $customer;

    #[ORM\Column(length: 16)]
    private string $brand;

    #[ORM\Column(name: 'first_six_digits', length: 6)]
    private string $firstSixDigits;

    #[ORM\Column(name: 'last_four_digits', length: 4)]
    private string $lastFourDigits;

    #[ORM\Column(name: 'holder_name', length: 64)]
    private string $holderName;

    #[ORM\Column(name: 'holder_document', length: 32, nullable: true)]
    private ?string $holderDocument = null;

    #[ORM\Column(name: 'exp_month')]
    private int $expMonth;

    #[ORM\Column(name: 'exp_year')]
    private int $expYear;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $label = null;

    #[ORM\Column]
    private string $status = 'active';

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $billingAddress = null;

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

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    public function setCustomer(Customer $customer): static
    {
        $this->customer = $customer;

        return $this;
    }

    public function getBrand(): string
    {
        return $this->brand;
    }

    public function setBrand(string $brand): static
    {
        $this->brand = $brand;

        return $this;
    }

    public function getFirstSixDigits(): string
    {
        return $this->firstSixDigits;
    }

    public function setFirstSixDigits(string $firstSixDigits): static
    {
        $this->firstSixDigits = $firstSixDigits;

        return $this;
    }

    public function getLastFourDigits(): string
    {
        return $this->lastFourDigits;
    }

    public function setLastFourDigits(string $lastFourDigits): static
    {
        $this->lastFourDigits = $lastFourDigits;

        return $this;
    }

    public function getHolderName(): string
    {
        return $this->holderName;
    }

    public function setHolderName(string $holderName): static
    {
        $this->holderName = $holderName;

        return $this;
    }

    public function getHolderDocument(): ?string
    {
        return $this->holderDocument;
    }

    public function setHolderDocument(?string $holderDocument): static
    {
        $this->holderDocument = $holderDocument;

        return $this;
    }

    public function getExpMonth(): int
    {
        return $this->expMonth;
    }

    public function setExpMonth(int $expMonth): static
    {
        $this->expMonth = $expMonth;

        return $this;
    }

    public function getExpYear(): int
    {
        return $this->expYear;
    }

    public function setExpYear(int $expYear): static
    {
        $this->expYear = $expYear;

        return $this;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): static
    {
        $this->label = $label;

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

    public function getBillingAddress(): ?array
    {
        return $this->billingAddress;
    }

    public function setBillingAddress(?array $billingAddress): static
    {
        $this->billingAddress = $billingAddress;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
