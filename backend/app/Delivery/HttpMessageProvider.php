<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Enums\Channel;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final readonly class HttpMessageProvider implements MessageProvider
{
    private const IDEMPOTENCY_HEADER = 'Idempotency-Key';

    public function __construct(
        private string $baseUrl,
        private float $connectTimeoutSeconds,
        private float $timeoutSeconds,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (string) config('delivery.provider.url'),
            (float) config('delivery.provider.connect_timeout'),
            (float) config('delivery.provider.timeout'),
        );
    }

    public function send(Channel $channel, array $payload, string $idempotencyKey): SendResult
    {
        try {
            $response = Http::baseUrl($this->baseUrl)
                ->connectTimeout($this->connectTimeoutSeconds)
                ->timeout($this->timeoutSeconds)
                ->acceptJson()
                ->withHeaders([self::IDEMPOTENCY_HEADER => $idempotencyKey])
                ->post($channel->value, $payload);
        } catch (ConnectionException $exception) {
            return SendResult::transient(
                "Could not reach the provider: {$exception->getMessage()}",
                DeliveryErrorCode::ProviderUnreachable,
                providerMayHaveAccepted: $this->timedOutAfterConnecting($exception),
            );
        }

        return $this->classify($response);
    }

    private function classify(Response $response): SendResult
    {
        $status = $response->status();
        $reason = "Provider answered {$status}: {$response->body()}";

        return match (true) {
            $response->successful() => SendResult::sent((string) $response->json('id')),
            $status === 429 => SendResult::rateLimited($this->retryAfterSeconds($response), $reason),
            $response->serverError() => SendResult::transient($reason, providerMayHaveAccepted: true),
            default => SendResult::permanent($reason),
        };
    }

    /**
     * A refused or never-opened connection proves nothing was received. A timeout after the connection opened
     * means the request may have been processed even though no answer came back in time.
     */
    private function timedOutAfterConnecting(ConnectionException $exception): bool
    {
        $previous = $exception->getPrevious();
        if (! $previous instanceof ConnectException) {
            return false;
        }

        $context = $previous->getHandlerContext();

        return ($context['errno'] ?? null) === CURLE_OPERATION_TIMEDOUT && ($context['connect_time'] ?? 0.0) > 0.0;
    }

    /** Retry-After is either a number of seconds or an HTTP date (RFC 7231); anything else is unusable. */
    private function retryAfterSeconds(Response $response): ?int
    {
        $header = $response->header('Retry-After');

        if (ctype_digit($header)) {
            return (int) $header;
        }

        // The format's "GMT" is only literal text, so the zone has to be given or the default one is used.
        $date = DateTimeImmutable::createFromFormat(DateTimeInterface::RFC7231, $header, new DateTimeZone('UTC'));
        if ($date === false) {
            return null;
        }

        return max(0, $date->getTimestamp() - now()->getTimestamp());
    }
}
