<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ApiRequestLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * HTTP traffic log of the /core/v5 API surface: what the project sent and
 * what the gateway returned. Not for /dashboard pages or static assets.
 *
 * Security: the Authorization header is never stored — only a summary of
 * the authenticated key label (sk_ values stay out of the log).
 */
#[ORM\Entity(repositoryClass: ApiRequestLogRepository::class)]
#[ORM\Table(name: 'api_request_logs', indexes: [new ORM\Index(name: 'idx_request_logs_created', columns: ['created_at'])])]
class ApiRequestLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 10)]
    private string $method = 'GET';

    #[ORM\Column(length: 255)]
    private string $path = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $queryString = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $headers = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $requestBody = null;

    #[ORM\Column]
    private int $status = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $responseBody = null;

    #[ORM\Column(name: 'duration_ms', nullable: true)]
    private ?int $durationMs = null;

    #[ORM\Column(name: 'key_label', length: 80, nullable: true)]
    private ?string $keyLabel = null;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function setMethod(string $method): static
    {
        $this->method = $method;

        return $this;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function setPath(string $path): static
    {
        $this->path = $path;

        return $this;
    }

    public function getQueryString(): ?string
    {
        return $this->queryString;
    }

    public function setQueryString(?string $queryString): static
    {
        $this->queryString = $queryString;

        return $this;
    }

    public function getHeaders(): ?array
    {
        return $this->headers;
    }

    public function setHeaders(?array $headers): static
    {
        $this->headers = $headers;

        return $this;
    }

    public function getRequestBody(): ?string
    {
        return $this->requestBody;
    }

    public function setRequestBody(?string $requestBody): static
    {
        $this->requestBody = $requestBody;

        return $this;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function setStatus(int $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getResponseBody(): ?string
    {
        return $this->responseBody;
    }

    public function setResponseBody(?string $responseBody): static
    {
        $this->responseBody = $responseBody;

        return $this;
    }

    public function getDurationMs(): ?int
    {
        return $this->durationMs;
    }

    public function setDurationMs(?int $durationMs): static
    {
        $this->durationMs = $durationMs;

        return $this;
    }

    public function getKeyLabel(): ?string
    {
        return $this->keyLabel;
    }

    public function setKeyLabel(?string $keyLabel): static
    {
        $this->keyLabel = $keyLabel;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
