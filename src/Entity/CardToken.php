<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CardTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Short-lived client-side card token (POST /core/v5/tokens), the target of
 * pagarme.js / TokenizeCard.js flows. Ids look like token_XXXXXXXXXXXXXXXX.
 *
 * Local dev deviations (documented): the full PAN is stored so the card
 * simulator can apply its suffix rules, and consumption does not enforce
 * the 1-minute expiry.
 */
#[ORM\Entity(repositoryClass: CardTokenRepository::class)]
#[ORM\Table(name: 'card_tokens', indexes: [new ORM\Index(name: 'idx_card_tokens_expires', columns: ['expires_at'])])]
class CardToken
{
    #[ORM\Id]
    #[ORM\Column(length: 32)]
    private string $id;

    #[ORM\Column(length: 16)]
    private string $type = 'card';

    #[ORM\Column(type: Types::TEXT)]
    private string $number;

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

    #[ORM\Column(length: 4, nullable: true)]
    private ?string $cvv = null;

    #[ORM\Column(length: 20)]
    private string $brand;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $label = null;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $expiresAt;

    public function __construct(string $id, string $number, string $brand)
    {
        $this->id = $id;
        $this->number = $number;
        $this->brand = $brand;
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->createdAt = $now;
        // Real gateway tokens live for about one minute.
        $this->expiresAt = $now->modify('+60 seconds');
        $this->firstSixDigits = substr($number, 0, 6);
        $this->lastFourDigits = substr($number, -4);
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

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getFirstSixDigits(): string
    {
        return $this->firstSixDigits;
    }

    public function getLastFourDigits(): string
    {
        return $this->lastFourDigits;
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

    public function getCvv(): ?string
    {
        return $this->cvv;
    }

    public function setCvv(?string $cvv): static
    {
        $this->cvv = $cvv;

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

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }
}
