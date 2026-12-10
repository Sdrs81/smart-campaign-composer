<?php

declare(strict_types=1);

use App\Delivery\DeliveryErrorCode;
use App\Delivery\HttpMessageProvider;
use App\Delivery\SendOutcome;
use App\Delivery\SendResult;
use App\Enums\Channel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

// Needs the framework for the Http facade, so it lives in Feature although it touches no database.

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('delivery.provider.url', 'http://provider.test');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function sendSms(): SendResult
{
    return HttpMessageProvider::fromConfig()->send(Channel::Sms, ['to' => '+905551112233', 'body' => 'Hi'], 'key-123');
}

it('classifies a 2xx answer as sent and sends the Idempotency-Key header', function (): void {
    Http::fake(['provider.test/*' => Http::response(['id' => 'abc', 'status' => 'accepted'], 200)]);

    $result = sendSms();

    expect($result->outcome)->toBe(SendOutcome::Sent)
        ->and($result->providerMessageId)->toBe('abc');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://provider.test/sms'
        && $request->method() === 'POST'
        && $request->header('Idempotency-Key') === ['key-123']
        && $request->data() === ['to' => '+905551112233', 'body' => 'Hi']);
});

it('classifies 429 as rate limited and reads Retry-After', function (): void {
    Http::fake(['provider.test/*' => Http::response('slow down', 429, ['Retry-After' => '2'])]);

    $result = sendSms();

    expect($result->outcome)->toBe(SendOutcome::RateLimited)
        ->and($result->retryAfterSeconds)->toBe(2)
        ->and($result->errorCode)->toBe(DeliveryErrorCode::ProviderBusy);
});

it('reads Retry-After given as an HTTP date as the seconds until then', function (string $header, int $expectedSeconds): void {
    Carbon::setTestNow('2015-10-21 07:27:50 UTC');
    Http::fake(['provider.test/*' => Http::response('slow down', 429, ['Retry-After' => $header])]);

    expect(sendSms()->retryAfterSeconds)->toBe($expectedSeconds);
})->with([
    'a date in the future' => ['Wed, 21 Oct 2015 07:28:00 GMT', 10],
    'a date in the past' => ['Wed, 21 Oct 2015 07:00:00 GMT', 0],
]);

it('leaves retry-after empty when a 429 carries no usable header', function (string $header): void {
    Http::fake(['provider.test/*' => Http::response('slow down', 429, ['Retry-After' => $header])]);

    expect(sendSms()->retryAfterSeconds)->toBeNull();
})->with(['soon', 'Wed, 99 Foo 2015 07:28:00 GMT', '-5', '']);

it('classifies 5xx as transient', function (int $status): void {
    Http::fake(['provider.test/*' => Http::response('boom', $status)]);

    $result = sendSms();

    expect($result->outcome)->toBe(SendOutcome::Transient)
        ->and($result->errorCode)->toBe(DeliveryErrorCode::ProviderError);
})->with([500, 503, 504]);

it('classifies a connection failure or timeout as transient and unreachable', function (): void {
    Http::fake(['provider.test/*' => Http::failedConnection()]);

    $result = sendSms();

    expect($result->outcome)->toBe(SendOutcome::Transient)
        ->and($result->errorCode)->toBe(DeliveryErrorCode::ProviderUnreachable);
});

it('classifies other 4xx as permanent', function (int $status): void {
    Http::fake(['provider.test/*' => Http::response('bad', $status)]);

    $result = sendSms();

    expect($result->outcome)->toBe(SendOutcome::Permanent)
        ->and($result->errorCode)->toBe(DeliveryErrorCode::ProviderRejected)
        ->and($result->reason)->toContain((string) $status);
})->with([400, 404, 422]);
