<?php

declare(strict_types=1);

namespace App\Segment;

use App\Exceptions\CampaignAudienceUnavailable;
use App\Models\Campaign;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A person's edit of the rule the model proposed. It goes through the same parser as the model's answer and
 * ends the same way as running the audience again: counts are taken anew and the saved text is dropped.
 * The brief and the unsupported criteria stay as they were.
 */
final class UpdateCampaignAudienceRule
{
    public function __construct(
        private readonly SegmentRuleParser $parser,
        private readonly AudienceService $audience,
    ) {}

    /** @param  array<mixed>  $input */
    public function __invoke(Campaign $campaign, array $input): Campaign
    {
        $this->assertEditable($campaign);

        $rule = $this->parser->parse($input);
        if ($rule instanceof ValidationErrors) {
            throw ValidationException::withMessages($this->messagesByPath($rule));
        }

        $summary = $this->audience->summarize($rule);

        return DB::transaction(function () use ($campaign, $rule, $summary): Campaign {
            // Re-read under a lock so an approval made while the audience was counted is not overwritten.
            $locked = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $this->assertEditable($locked);
            $locked->defineAudience($rule->toArray(), $locked->unsupported_criteria ?? [], $summary->toArray());
            $locked->save();
            // The text was checked against the old audience's longest values, so it cannot stay as if still valid.
            $locked->messages()->delete();

            return $locked;
        });
    }

    private function assertEditable(Campaign $campaign): void
    {
        $campaign->assertAudienceCanBeDefined();

        if ($campaign->segment_rule === null) {
            throw CampaignAudienceUnavailable::noRule($campaign->status);
        }
    }

    /** @return array<string, list<string>> */
    private function messagesByPath(ValidationErrors $errors): array
    {
        $byPath = [];
        foreach ($errors->errors as $error) {
            $byPath[$error['path']][] = $error['message'];
        }

        return $byPath;
    }
}
