<?php declare(strict_types=1);

namespace Aaix\StripePayments\Api;

final class StripeException extends \RuntimeException
{
    /**
     * @param array<string, mixed>|null $paymentIntent
     */
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        public readonly ?string $errorCode = null,
        public readonly ?string $declineCode = null,
        public readonly ?array $paymentIntent = null,
        public readonly ?string $requestRef = null,
        public readonly bool $isOutcomeUnknown = false,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }

    public function isPermissionDenied(): bool
    {
        return $this->httpStatus === 403;
    }

    public function isAuthenticationFailure(): bool
    {
        return $this->httpStatus === 401;
    }

    public function reason(): ?string
    {
        return $this->declineCode ?? $this->errorCode;
    }
}
