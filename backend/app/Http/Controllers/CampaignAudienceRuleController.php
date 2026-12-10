<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAudienceRuleRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use App\Segment\UpdateCampaignAudienceRule;

class CampaignAudienceRuleController extends Controller
{
    public function __invoke(Campaign $campaign, UpdateAudienceRuleRequest $request, UpdateCampaignAudienceRule $updateRule): CampaignResource
    {
        return new CampaignResource($updateRule($campaign, $request->rule()));
    }
}
