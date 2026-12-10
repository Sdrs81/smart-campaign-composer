<?php

declare(strict_types=1);

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\Customer;
use App\Segment\FieldRegistry;
use App\Segment\Operator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function editedRuleBody(array $conditions): array
{
    return ['version' => 1, 'conditions' => $conditions];
}

function campaignWithProposedRule(): Campaign
{
    $campaign = Campaign::create(['brief' => 'Kadın müşterilerimize özel bir kampanya']);
    $campaign->defineAudience(
        editedRuleBody([['field' => 'gender', 'operator' => 'eq', 'value' => 'female']]),
        ['iPhone kullananlar'],
        ['channel_counts' => ['sms' => 0, 'email' => 0], 'unique_total' => 0, 'sample' => [], 'longest_values' => ['sms' => [], 'email' => []]],
    );
    $campaign->save();

    return $campaign;
}

it('replaces the rule, counts the audience again and keeps the brief and the unsupported criteria', function (): void {
    Customer::factory()->create(['gender' => 'female', 'city' => 'İstanbul']);
    Customer::factory()->create(['gender' => 'female', 'city' => 'Ankara']);
    Customer::factory()->create(['gender' => 'male', 'city' => 'İstanbul']);
    $campaign = campaignWithProposedRule();

    $this->putJson("/api/campaigns/{$campaign->id}/audience/rule", editedRuleBody([
        ['field' => 'gender', 'operator' => 'eq', 'value' => 'female'],
        ['field' => 'city', 'operator' => 'in', 'value' => ['İstanbul']],
    ]))
        ->assertOk()
        ->assertJsonPath('data.status', 'audience_ready')
        ->assertJsonPath('data.segment_rule.conditions.1.field', 'city')
        ->assertJsonPath('data.audience_counts.unique_total', 1)
        ->assertJsonPath('data.unsupported_criteria.0', 'iPhone kullananlar')
        ->assertJsonPath('data.brief', 'Kadın müşterilerimize özel bir kampanya');
});

it('lets a condition be dropped', function (): void {
    Customer::factory()->create(['gender' => 'female']);
    Customer::factory()->create(['gender' => 'male']);
    $campaign = campaignWithProposedRule();

    $this->putJson("/api/campaigns/{$campaign->id}/audience/rule", editedRuleBody([['field' => 'gender', 'operator' => 'in', 'value' => ['female', 'male']]]))
        ->assertOk()
        ->assertJsonCount(1, 'data.segment_rule.conditions')
        ->assertJsonPath('data.audience_counts.unique_total', 2);
});

it('drops the saved messages and moves the campaign back to audience_ready', function (): void {
    $campaign = campaignWithProposedRule();
    $campaign->setContent();
    $campaign->save();
    $campaign->messages()->create(['channel' => 'sms', 'subject' => null, 'body' => 'Merhaba', 'source' => 'llm']);

    $this->putJson("/api/campaigns/{$campaign->id}/audience/rule", editedRuleBody([['field' => 'gender', 'operator' => 'eq', 'value' => 'male']]))
        ->assertOk();

    expect($campaign->fresh()->messages)->toHaveCount(0)
        ->and($campaign->fresh()->status)->toBe(CampaignStatus::AudienceReady);
});

it('answers 422 with the problems keyed by path and leaves the stored rule unchanged', function (): void {
    $campaign = campaignWithProposedRule();

    $this->putJson("/api/campaigns/{$campaign->id}/audience/rule", editedRuleBody([
        ['field' => 'age', 'operator' => 'between', 'value' => [30, 20]],
        ['field' => 'shoe_size', 'operator' => 'eq', 'value' => 42],
    ]))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['errors' => ['conditions[0].value', 'conditions[1].field']]]]);

    expect($campaign->fresh()->segment_rule['conditions'][0]['field'])->toBe('gender');
});

it('refuses SQL-like text as a field, a value or a list item, and keeps the stored rule', function (): void {
    Customer::factory()->create(['city' => 'İzmir']);
    $campaign = campaignWithProposedRule();
    $sql = "'; DROP TABLE customers; --";

    $this->putJson("/api/campaigns/{$campaign->id}/audience/rule", editedRuleBody([
        ['field' => 'gender', 'operator' => 'eq', 'value' => $sql],
        ['field' => 'city', 'operator' => 'in', 'value' => ['İzmir', $sql]],
        ['field' => 'age', 'operator' => 'gte', 'value' => $sql],
        ['field' => $sql, 'operator' => 'eq', 'value' => 'x'],
    ]))
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['errors' => ['conditions[0].value', 'conditions[1].value[1]', 'conditions[2].value', 'conditions[3].field']]]]);

    expect($campaign->fresh()->segment_rule['conditions'][0]['field'])->toBe('gender')
        ->and(Customer::query()->count())->toBe(1);
});

it('answers 422 for a rule with no conditions or no conditions list', function (): void {
    $campaign = campaignWithProposedRule();

    $this->putJson("/api/campaigns/{$campaign->id}/audience/rule", editedRuleBody([]))
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['errors' => ['conditions']]]]);
    $this->putJson("/api/campaigns/{$campaign->id}/audience/rule", ['version' => 1])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');
});

it('answers 409 for an approved campaign', function (): void {
    $campaign = campaignWithProposedRule();
    $campaign->setContent();
    $campaign->approve();
    $campaign->save();

    $this->putJson("/api/campaigns/{$campaign->id}/audience/rule", editedRuleBody([['field' => 'gender', 'operator' => 'eq', 'value' => 'male']]))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'invalid_campaign_transition');

    expect($campaign->fresh()->status)->toBe(CampaignStatus::Approved);
});

it('answers 409 and changes nothing when the campaign is approved while the audience is being counted', function (): void {
    Customer::factory()->create(['gender' => 'male']);
    $campaign = campaignWithProposedRule();
    $campaign->setContent();
    $campaign->save();
    $campaign->messages()->create(['channel' => 'sms', 'subject' => null, 'body' => 'Merhaba', 'source' => 'llm']);

    // The approval lands on the first read of customers, i.e. after the first check and before the locked one.
    $approved = false;
    DB::listen(function ($query) use (&$approved, $campaign): void {
        if (! $approved && str_contains($query->sql, 'from "customers"')) {
            $approved = true;
            DB::table('campaigns')->where('id', $campaign->id)->update(['status' => CampaignStatus::Approved->value]);
        }
    });

    $this->putJson("/api/campaigns/{$campaign->id}/audience/rule", editedRuleBody([['field' => 'gender', 'operator' => 'eq', 'value' => 'male']]))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'invalid_campaign_transition');

    expect($approved)->toBeTrue()
        ->and($campaign->fresh()->status)->toBe(CampaignStatus::Approved)
        ->and($campaign->fresh()->segment_rule['conditions'][0]['value'])->toBe('female')
        ->and($campaign->fresh()->messages)->toHaveCount(1);
});

it('answers 409 for a draft that has no rule to edit yet', function (): void {
    $campaign = Campaign::create(['brief' => 'Kadın müşterilerimize özel bir kampanya']);

    $this->putJson("/api/campaigns/{$campaign->id}/audience/rule", editedRuleBody([['field' => 'gender', 'operator' => 'eq', 'value' => 'male']]))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'campaign_audience_unavailable');
});

it('answers 404 for an unknown campaign', function (): void {
    $this->putJson('/api/campaigns/999999/audience/rule', editedRuleBody([]))->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('serves, from the registry, what the rule editor needs for every field', function (): void {
    $fields = collect($this->getJson('/api/content/rules')->assertOk()->json('data.segment.fields'))->keyBy('name');

    expect($fields->keys()->all())->toBe(array_keys(app(FieldRegistry::class)->all()))
        ->and($fields['gender']['type'])->toBe('enum')
        ->and($fields['gender']['values'])->toBe(['female', 'male'])
        ->and($fields['gender']['operators'])->toContain('eq', 'in', 'is_null')
        ->and($fields['age']['type'])->toBe('number')
        ->and([$fields['age']['min'], $fields['age']['max']])->toBe([0, 120])
        ->and($fields['age']['operators'])->toContain('between')
        ->and($fields['last_login_at']['type'])->toBe('date')
        ->and($fields['last_login_at']['operators'])->toContain('within_last_days')
        ->and($fields['last_login_at']['operators'])->not->toContain('eq');
});

it('serves the cities that exist as the values of the city field', function (): void {
    Customer::factory()->create(['city' => 'İzmir']);

    $fields = collect($this->getJson('/api/content/rules')->assertOk()->json('data.segment.fields'))->keyBy('name');

    expect($fields['city']['values'])->toContain('İzmir');
});

it('serves a value shape and a label for every operator, and the segment limits', function (): void {
    $response = $this->getJson('/api/content/rules')->assertOk();
    $operators = collect($response->json('data.segment.operators'))->keyBy('name');

    expect($operators->keys()->all())->toBe(array_map(fn (Operator $operator): string => $operator->value, Operator::cases()))
        ->and($operators['eq']['value_shape'])->toBe('single')
        ->and($operators['in']['value_shape'])->toBe('list')
        ->and($operators['between']['value_shape'])->toBe('range')
        ->and($operators['within_last_days']['value_shape'])->toBe('days')
        ->and($operators['is_null']['value_shape'])->toBe('none')
        ->and($operators->pluck('label')->filter()->count())->toBe($operators->count());

    $response->assertJsonPath('data.segment.limits', ['max_in_values' => 50, 'min_relative_days' => 1, 'max_relative_days' => 365]);
});
