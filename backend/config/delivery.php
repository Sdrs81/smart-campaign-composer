<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Content limits
    |--------------------------------------------------------------------------
    |
    | Single source of truth for message limits. LLM output and human edits go
    | through the same validator, and the frontend reads these through the
    | rules endpoint instead of keeping its own copy. Counts are in visible
    | characters, measured on the worst-case rendered text.
    |
    */

    'limits' => [
        'sms_body_max' => 160,
        'email_subject_max' => 80,
        'email_body_max' => 2000,
    ],

    'channels' => ['sms', 'email'],

    /*
    |--------------------------------------------------------------------------
    | Sending
    |--------------------------------------------------------------------------
    */

    // Global outbound limit per channel, shared by all workers.
    'rate_per_second' => (int) env('SEND_RATE_PER_SECOND', 100),

    // Kept well under claim_timeout_seconds: a worker waits holding a claim, and a longer wait would let
    // another worker take the row over.
    'rate_limit_max_wait_seconds' => 30,

    'workers_per_channel' => (int) env('WORKERS_PER_CHANNEL', 8),

    // The approval lock outlives a normal approval; a second click waits this long before getting a 409.
    'approval_lock_seconds' => 10,
    'approval_lock_wait_seconds' => 5,

    // A delivery stuck in "sending" longer than this is taken over by another worker (second layer against double sends).
    'claim_timeout_seconds' => 60,

    'provider' => [
        'url' => env('PROVIDER_URL', 'http://mock-provider:8080'),
        'connect_timeout' => 1,
        'timeout' => 3,
    ],

    // Retry policy: exponential backoff with full jitter, 429 honours Retry-After.
    'retry' => [
        'max_attempts' => 5,
        // A 429 does not use up an attempt, so this separate cap stops a provider that refuses forever
        // from keeping a delivery open for good.
        'max_rate_limited_answers' => 20,
        'base_delay_ms' => 200,
        'max_delay_ms' => 10000,
    ],

];
