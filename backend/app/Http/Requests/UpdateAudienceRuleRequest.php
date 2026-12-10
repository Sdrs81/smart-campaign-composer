<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The body is the rule itself. Only its outline is checked here; the conditions are checked by `SegmentRuleParser`. */
class UpdateAudienceRuleRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['conditions' => ['present', 'array']];
    }

    /** @return array<mixed> */
    public function rule(): array
    {
        return $this->json()->all();
    }
}
