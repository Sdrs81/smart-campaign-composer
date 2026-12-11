<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\CampaignStatus;
use Symfony\Component\HttpFoundation\Response;

/** The campaign has no audience rule to work on yet. */
class CampaignAudienceUnavailable extends ApiException
{
    public static function noRule(CampaignStatus $status): self
    {
        return new self(
            "The campaign has no audience rule to edit yet; it is '{$status->value}'. Define the audience from the brief first.",
            ['status' => $status->value],
        );
    }

    public function errorCode(): string
    {
        return 'campaign_audience_unavailable';
    }

    public function status(): int
    {
        return Response::HTTP_CONFLICT;
    }
}
