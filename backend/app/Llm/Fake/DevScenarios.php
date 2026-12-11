<?php

declare(strict_types=1);

namespace App\Llm\Fake;

use App\Llm\LlmRequest;
use App\Llm\LlmResponse;
use App\Llm\LlmUsage;
use App\Segment\SegmentRule;
use Closure;
use LogicException;

/**
 * Ready-made answers for running the app without an API key. The scenario is chosen by keywords in
 * the brief, from the fixtures in resources/llm-fixtures; a brief that matches none gets the generic one.
 * Fixtures are read in file-name order and the first keyword match wins.
 *
 * @phpstan-type Scenario array{name: string, keywords: list<string>, segment: array<string, mixed>, content: list<array{offer: string, sms: array{body: string}, email: array{subject: string, body: string}}>}
 */
final class DevScenarios
{
    // The pause between streamed pieces, so the text visibly appears instead of arriving at once.
    public const STREAM_DELAY_MIN_MS = 20;

    public const STREAM_DELAY_MAX_MS = 40;

    private const FIXTURES_DIRECTORY = __DIR__.'/../../../resources/llm-fixtures';

    private const BRIEF_PATTERN = '#<brief>(.*?)</brief>#s';

    private const NOTHING_EXPRESSIBLE = 'Briefteki ölçütlerin hiçbiri bir kitle koşuluna çevrilemedi.';

    // The line ContentPrompt writes the stored rule on; the JSON has no line break of its own.
    private const AUDIENCE_RULE_PATTERN = '#- how the audience was chosen: (\{.*\})\n</audience>#';

    // Two names keep an SMS inside its limit; a brief naming more gets the first two.
    private const MAX_CATEGORIES_NAMED = 2;

    // Reads naturally in "%CATEGORY% kategorisinde" when the brief names no category.
    private const NO_CATEGORY_NAMED = 'seçili ürün';

    // A rough size for the usage the call log shows; the real count comes from a real model.
    private const CHARACTERS_PER_TOKEN = 4;

    /** @var list<Scenario>|null */
    private ?array $scenarios = null;

    /**
     * @param  BriefReader|null  $reader  adds the filters the brief states itself (city, age, ...); without it the scenario's own rule is used
     * @param  Closure(string): int|null  $contentRun  counts content requests per brief key (1 for the first); without it every request gets the first variant
     */
    public function __construct(private readonly ?BriefReader $reader = null, private readonly ?Closure $contentRun = null) {}

    public function respond(LlmRequest $request): LlmResponse
    {
        $brief = $this->briefOf($request);
        $scenario = $this->scenarioFor($brief);
        $answer = match ($request->purpose) {
            'segment' => $this->segmentFor($scenario, $brief),
            // "Generate again" sends the same brief, so the run number steps through the variants; the audience
            // and the %OFFER% facts come from the brief alone and stay the same.
            'content' => $this->contentVariant($brief, $this->contentRun === null ? 0 : ($this->contentRun)(sha1($brief)) - 1, $this->audienceConditionsOf($request)),
            default => throw new LogicException("DevScenarios has no answer for purpose '{$request->purpose}'; supported: segment, content."),
        };
        $text = json_encode($answer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new LlmResponse($text, new LlmUsage($this->tokensOf($request), $this->estimateTokens($text)));
    }

    public function scenarioNameFor(string $brief): string
    {
        return $this->scenarioFor($brief)['name'];
    }

    public function variantCount(string $brief): int
    {
        return count($this->scenarioFor($brief)['content']);
    }

    /**
     * One ready-made SMS + email pair of the brief's scenario. Both texts are written with the same
     * %OFFER% slot, filled once from the brief (discount, single city, categories), so the key facts are
     * the same in the SMS and the email by construction. A fact the brief does not state falls back
     * to the variant's own default offer; city names are never written into the fixtures.
     *
     * @param  list<array{field: string, operator: string, value: mixed}>|null  $audienceConditions  the stored rule, which the marketer may have edited; without it the brief is read
     * @return array{sms: array{body: string}, email: array{subject: string, body: string}}
     */
    public function contentVariant(string $brief, int $variant = 0, ?array $audienceConditions = null): array
    {
        $variants = $this->scenarioFor($brief)['content'];
        $chosen = $variants[$variant % count($variants)];
        $facts = $this->reader?->facts($brief, $audienceConditions) ?? ['discount' => null, 'city' => null, 'categories' => []];

        $offer = $facts['discount'] !== null ? "%{$facts['discount']} indirim" : $chosen['offer'];
        if ($facts['city'] !== null) {
            $offer = "{$facts['city']} için {$offer}";
        }
        $category = implode(' ve ', array_slice($facts['categories'], 0, self::MAX_CATEGORIES_NAMED)) ?: self::NO_CATEGORY_NAMED;

        $fill = fn (string $text): string => $this->capitalizeSentences(strtr($text, ['%OFFER%' => $offer, '%CATEGORY%' => $category]));

        return [
            'sms' => ['body' => $fill($chosen['sms']['body'])],
            'email' => ['subject' => $fill($chosen['email']['subject']), 'body' => $fill($chosen['email']['body'])],
        ];
    }

    /**
     * A filled slot ("özel fırsat", "elektronik") is lower case, so it must be capitalised when it lands at
     * the start of the text, of a line or of a sentence. mb_strtoupper turns i into I, not the Turkish İ.
     */
    private function capitalizeSentences(string $text): string
    {
        return (string) preg_replace_callback(
            '/(^|[.!?]\s+|\n)(\p{Ll})/u',
            fn (array $match): string => $match[1].($match[2] === 'i' ? 'İ' : mb_strtoupper($match[2])),
            $text,
        );
    }

    /**
     * What the brief states decides the rule: a real model would not add a filter the brief never
     * mentions, so the scenario's own conditions are the answer only for a brief that states none.
     * The criteria the fake knows it cannot express are listed next to the scenario's own.
     *
     * @param  Scenario  $scenario
     * @return array<string, mixed>
     */
    private function segmentFor(array $scenario, string $brief): array
    {
        $segment = $scenario['segment'];
        if ($this->reader === null) {
            return $segment;
        }

        $segment['unsupported_criteria'] = array_values(array_unique([...$segment['unsupported_criteria'], ...$this->reader->unsupported($brief)]));
        $read = $this->reader->read($brief);
        if ($read === []) {
            // A brief that only states what cannot be filtered gets no rule, as a real model would answer,
            // instead of the scenario's "everyone" rule next to a list of ignored criteria.
            if ($segment['unsupported_criteria'] !== []) {
                $segment['rule']['conditions'] = [];
                $segment['explanation'] = self::NOTHING_EXPRESSIBLE;
            }

            return $segment;
        }

        $conditions = array_slice($read, 0, SegmentRule::MAX_CONDITIONS);
        $segment['rule']['conditions'] = $conditions;
        $segment['explanation'] = $this->reader->describe($conditions);

        return $segment;
    }

    /** @return Scenario */
    private function scenarioFor(string $brief): array
    {
        $folded = BriefReader::fold($brief);
        $generic = null;

        foreach ($this->scenarios() as $scenario) {
            if ($scenario['keywords'] === []) {
                $generic = $scenario;

                continue;
            }
            foreach ($scenario['keywords'] as $keyword) {
                if (str_contains($folded, $keyword)) {
                    return $scenario;
                }
            }
        }

        return $generic ?? throw new LogicException('No generic fixture (one with "keywords": []) in '.self::FIXTURES_DIRECTORY.'.');
    }

    /** The brief is in the first user message; later messages of a repair round repeat other text. */
    private function briefOf(LlmRequest $request): string
    {
        preg_match(self::BRIEF_PATTERN, $request->messages[0]['content'] ?? '', $match);

        return $match[1] ?? '';
    }

    /**
     * The conditions the content request carries as the description of the chosen audience (the stored
     * rule as JSON); null when the request has none, e.g. a bare brief.
     *
     * @return list<array{field: string, operator: string, value: mixed}>|null
     */
    private function audienceConditionsOf(LlmRequest $request): ?array
    {
        if (preg_match(self::AUDIENCE_RULE_PATTERN, $request->messages[0]['content'] ?? '', $match) !== 1) {
            return null;
        }
        $stored = json_decode($match[1], true);
        $conditions = is_array($stored) ? ($stored['rule']['conditions'] ?? null) : null;

        return is_array($conditions) ? array_values($conditions) : null;
    }

    /** @return list<Scenario> */
    private function scenarios(): array
    {
        if ($this->scenarios !== null) {
            return $this->scenarios;
        }

        $files = glob(self::FIXTURES_DIRECTORY.'/*.json') ?: [];
        sort($files);
        $this->scenarios = array_map(function (string $file): array {
            $scenario = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $scenario['keywords'] = array_map(BriefReader::fold(...), $scenario['keywords']);

            return $scenario;
        }, $files);

        return $this->scenarios;
    }

    private function tokensOf(LlmRequest $request): int
    {
        return $this->estimateTokens($request->system.json_encode($request->messages, JSON_UNESCAPED_UNICODE));
    }

    private function estimateTokens(string $text): int
    {
        return (int) ceil(mb_strlen($text) / self::CHARACTERS_PER_TOKEN);
    }
}
