<?php

declare(strict_types=1);

namespace App\Delivery;

final readonly class SendResult
{
    private function __construct(
        public SendOutcome $outcome,
        public ?int $retryAfterSeconds = null,
        public ?string $reason = null,
        public ?string $providerMessageId = null,
        public ?DeliveryErrorCode $errorCode = null,
        public bool $providerMayHaveAccepted = false,
    ) {}

    public static function sent(string $providerMessageId): self
    {
        return new self(SendOutcome::Sent, providerMessageId: $providerMessageId);
    }

    /**
     * @param  ?int  $retryAfterSeconds  null when the provider sent no usable Retry-After header
     */
    public static function rateLimited(?int $retryAfterSeconds, string $reason): self
    {
        return new self(SendOutcome::RateLimited, $retryAfterSeconds, $reason, errorCode: DeliveryErrorCode::ProviderBusy);
    }

    /**
     * @param  DeliveryErrorCode  $errorCode  what the dashboard tells the marketer; a server error unless the provider was not reached
     * @param  bool  $providerMayHaveAccepted  true when the request got to the provider but no clear answer came back, so the message may have gone out anyway
     */
    public static function transient(string $reason, DeliveryErrorCode $errorCode = DeliveryErrorCode::ProviderError, bool $providerMayHaveAccepted = false): self
    {
        return new self(SendOutcome::Transient, reason: $reason, errorCode: $errorCode, providerMayHaveAccepted: $providerMayHaveAccepted);
    }

    public static function permanent(string $reason): self
    {
        return new self(SendOutcome::Permanent, reason: $reason, errorCode: DeliveryErrorCode::ProviderRejected);
    }
}
