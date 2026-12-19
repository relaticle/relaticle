<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Kinds;

use App\Contracts\AiCredits;
use App\Contracts\Entitlements;
use App\Enums\CreationSource;
use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\CustomAttributes\OpenValueQuery;
use App\Rules\ValidCustomAttributes;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributeMerger;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Ai;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\ProviderToolCall;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\AutofillMode;
use Relaticle\Enrichment\Enums\EnrichedAttribute;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Queries\RecordFactsQuery;

final readonly class AttributesAutofill
{
    public const array TYPES = [
        CustomAttributeType::TEXT, CustomAttributeType::TEXTAREA, CustomAttributeType::NUMBER, CustomAttributeType::CURRENCY,
        CustomAttributeType::SELECT, CustomAttributeType::MULTI_SELECT, CustomAttributeType::TAGS_INPUT, CustomAttributeType::TOGGLE,
        CustomAttributeType::DATE, CustomAttributeType::LINK,
    ];

    public const int MAX_TEXT = 2000;

    public const int MAX_SOURCES = 10;

    private const array WEB_PROVIDERS = [Lab::Anthropic->value, Lab::OpenAI->value];

    public function __construct(private AiCredits $credits, private RecordFactsQuery $facts, private OpenValueQuery $openValues) {}

    public static function allowed(?string $workspaceId): bool
    {
        $current = resolve(CurrentWorkspace::class)->get();
        $workspace = $workspaceId === null ? null
            : ($current?->getKey() === $workspaceId ? $current : Workspace::query()->find($workspaceId));

        return $workspace instanceof Workspace && resolve(Entitlements::class)->allowsAutofill($workspace);
    }

    public static function supports(?string $entityType, ?string $type, ?string $code = null): bool
    {
        return EnrichmentKind::forEntityType((string) $entityType) instanceof EnrichmentKind
            && in_array(CustomAttributeType::tryFrom((string) $type), self::TYPES, true)
            && ! in_array($code, EnrichmentKind::targets(), true);
    }

    public static function offers(CustomAttribute $attribute): bool
    {
        return self::supports($attribute->entity_type, $attribute->type, $attribute->code) && ! EnrichedAttribute::marks($attribute);
    }

    public static function fills(CustomAttribute $attribute): bool
    {
        return $attribute->active && self::offers($attribute)
            && AutofillSetting::fromAdditional($attribute->settings->additional)->mode === AutofillMode::Ai;
    }

    public function model(): string
    {
        return Ai::textProvider($this->provider())->cheapestTextModel();
    }

    public function searches(Workspace $workspace, CustomAttribute $attribute): bool
    {
        return AutofillSetting::fromAdditional($attribute->settings->additional)->web && $workspace->ai_settings->webSearch
            && in_array($this->provider(), self::WEB_PROVIDERS, true);
    }

    public function quote(Workspace $workspace, CustomAttribute $attribute, int $records): int
    {
        return resolve(Entitlements::class)->metersCredits($workspace)
            ? $this->credits->quote($this->model(), $this->searches($workspace, $attribute)) * $records
            : 0;
    }

    public function open(?Enrichment $row, Model $record, CustomAttribute $attribute): bool
    {
        if (! $record instanceof People && ! $record instanceof Company) {
            return false;
        }

        $current = self::normalized($record->getCustomAttributeValue($attribute));

        return $this->openValues->open($record, $attribute) || ($row instanceof Enrichment && $this->last($row) !== null && $current === self::normalized($this->last($row)['after']));
    }

    /** @return array<string, mixed> */
    public function fill(Enrichment $row, Model $record, CustomAttribute $attribute, User $actor): array
    {
        $workspace = Workspace::query()->findOrFail($row->workspace_id);
        $record->load('customAttributeValues.customAttribute');
        if ((! $record instanceof People && ! $record instanceof Company) || ! $this->open($row, $record, $attribute)) {
            return ['status' => EnrichmentStatus::NoMatch, 'error' => 'filled'];
        }

        if ($this->credits->remaining($workspace) < $this->quote($workspace, $attribute, 1)) {
            return ['status' => EnrichmentStatus::Failed, 'error' => 'credits'];
        }

        $response = $this->ask($record, $attribute, $this->searches($workspace, $attribute));
        $answer = $response instanceof StructuredAgentResponse ? $response->structured : [];
        $searches = $this->countSearches($response);
        $value = $this->valid($record, $attribute, $this->value($attribute, $answer['value'] ?? null));
        if ($value !== null || $searches > 0) {
            $usage = $response->usage;
            $this->credits->charge($workspace, $actor, $response->meta->model ?: $this->model(), $usage->uncachedInputTokens(), $usage->outputTokens, $searches, "autofill-{$row->id}-{$row->attempt}");
        }

        $written = $value === null ? false : $this->write($row, $record, $attribute, $actor, $value, $answer);

        return ['status' => $written ? EnrichmentStatus::Applied : EnrichmentStatus::NoMatch, 'error' => null, 'looked_up_at' => now()];
    }

    /** @return array<string, mixed>|null */
    public function last(Enrichment $row): ?array
    {
        $entries = array_filter($row->writtenEntries(), static fn (array $entry): bool => ($entry['rule'] ?? null) === 'ai');

        return $entries === [] ? null : end($entries);
    }

    private function provider(): string
    {
        return (string) config('enrichment.autofill.provider');
    }

    private function ask(Model $record, CustomAttribute $attribute, bool $web): AgentResponse
    {
        $setting = AutofillSetting::fromAdditional($attribute->settings->additional);
        $facts = $this->facts->for($record, $attribute);
        $lines = implode("\n", array_map(static fn (string $label, string $value): string => "{$label}: {$value}", array_keys($facts), $facts));
        $entity = $record instanceof Company ? 'company' : 'person';
        $type = CustomAttributeType::from($attribute->type);
        $options = array_values($attribute->options->pluck('name')->filter(static fn (mixed $name): bool => is_string($name))->all());

        return new AutofillAgent($type, $options, $web)->prompt(
            "<attribute>{$attribute->name} ({$type->value}) on a {$entity}</attribute>\n"
            ."<instruction>{$setting->prompt}</instruction>\n<record>\n{$lines}\n</record>",
            provider: $this->provider(),
        );
    }

    private function countSearches(AgentResponse $response): int
    {
        return $response->steps
            ->flatMap(static fn (Step $step): array => $step->providerToolCalls)
            ->filter(static fn (ProviderToolCall $call): bool => ($call->type === 'server_tool_use' && ($call->data['name'] ?? null) === 'web_search')
                || ($call->type === 'web_search_call' && ($call->data['action']['type'] ?? null) === 'search'))
            ->count();
    }

    private function value(CustomAttribute $attribute, mixed $answer): mixed
    {
        $strings = array_values(array_unique(array_filter(array_map(
            static fn (mixed $item): string => is_string($item) ? trim($item) : '',
            is_array($answer) ? $answer : [$answer],
        ), static fn (string $item): bool => $item !== '')));

        return match (CustomAttributeType::from($attribute->type)) {
            CustomAttributeType::TEXT, CustomAttributeType::TEXTAREA => is_string($answer) && trim($answer) !== '' && mb_strlen(trim($answer)) <= self::MAX_TEXT ? trim($answer) : null,
            CustomAttributeType::NUMBER => is_int($answer) || (is_float($answer) && floor($answer) === $answer) ? (int) $answer : null,
            CustomAttributeType::CURRENCY => is_int($answer) || is_float($answer) ? (float) $answer : null,
            CustomAttributeType::TOGGLE => is_bool($answer) ? $answer : null,
            CustomAttributeType::DATE => is_string($answer) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($answer), $parts) === 1
                && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? trim($answer) : null,
            CustomAttributeType::SELECT => is_string($answer) ? $this->options($attribute, [$answer])[0] ?? null : null,
            CustomAttributeType::MULTI_SELECT => $this->options($attribute, $strings) ?: null,
            CustomAttributeType::LINK => is_string($answer) && $strings !== [] ? $strings : null,
            default => $strings ?: null,
        };
    }

    /**
     * @param  list<string>  $names
     * @return list<string|int>
     */
    private function options(CustomAttribute $attribute, array $names): array
    {
        $wanted = array_map(mb_strtolower(...), $names);

        return array_values($attribute->options
            ->filter(static fn (CustomAttributeOption $option): bool => in_array(mb_strtolower($option->name), $wanted, true))
            ->map(static fn (CustomAttributeOption $option): string|int => $option->getKey())
            ->all());
    }

    private function valid(People|Company $record, CustomAttribute $attribute, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        $values = [$attribute->code => $value];
        $rules = new ValidCustomAttributes($record->workspace_id, $record->getMorphClass(), $record->getKey())->toRules($values);

        return validator(['custom_attributes' => $values], $rules)->fails() ? null : $value;
    }

    /** @param array<array-key, mixed> $answer */
    private function write(Enrichment $row, People|Company $record, CustomAttribute $attribute, User $actor, mixed $value, array $answer): bool
    {
        return DB::transaction(function () use ($row, $record, $attribute, $actor, $value, $answer): bool {
            // Shared, so value writes elsewhere go on; first, because a delete locks the attribute before cascading to the rows.
            // Rows go before the record, in the order every other enrichment writer takes them.
            $current = CustomAttribute::query()->withoutGlobalScopes()->whereKey($attribute->getKey())->sharedLock()->first();
            $locked = Enrichment::query()->forRecord($record)->whereKey($row->getKey())->lockForUpdate()->first();
            if (! $current instanceof CustomAttribute || ! self::fills($current) || ! self::allowed($row->workspace_id) || ! $locked instanceof Enrichment) {
                return false;
            }

            $fresh = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $fresh->setRelation('customAttributeValues', $fresh->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
            if (! $this->open($locked, $fresh, $attribute)) {
                return false;
            }

            $previous = $this->last($locked);
            $before = blank(self::normalized($fresh->getCustomAttributeValue($attribute))) ? null : $previous['before'] ?? null;
            $confidence = is_numeric($answer['confidence'] ?? null) ? round(min(1, max(0, (float) $answer['confidence'])), 2) : null;
            CurrentSource::during(CreationSource::AI, static fn (): bool => CustomAttributes::writing(WriteSource::Ai, static fn (): bool => $fresh->update(
                CustomAttributeMerger::merge($fresh, ['custom_attributes' => [$attribute->code => $value]]),
            ), $actor, $confidence));
            $locked->update(['written' => [...$locked->writtenEntries(), [
                'target' => $attribute->code, 'before' => $before, 'after' => $value, 'rule' => 'ai', 'at' => now()->toIso8601ZuluString(),
                'candidate' => null, 'confidence' => $confidence, 'sources' => $this->sources($answer['sources'] ?? null),
            ]]]);

            return true;
        });
    }

    /** @return list<string> */
    private function sources(mixed $sources): array
    {
        $urls = array_filter(is_array($sources) ? $sources : [], static fn (mixed $url): bool => is_string($url) && mb_strlen($url) <= 2048
            && preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false);

        return array_slice(array_values(array_unique($urls)), 0, self::MAX_SOURCES);
    }

    private static function normalized(mixed $value): mixed
    {
        return match (true) {
            $value instanceof CarbonInterface => $value->toDateString(),
            $value instanceof Collection => self::normalized($value->all()),
            is_array($value) => array_map(self::normalized(...), array_values($value)),
            is_string($value) => Str::of($value)->trim()->toString(),
            is_int($value) => (float) $value,
            default => $value,
        };
    }
}
