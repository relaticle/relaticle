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
use App\Support\CustomAttributeDefinitionValidator;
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
use Relaticle\Enrichment\Enums\AutofillType;
use Relaticle\Enrichment\Enums\EnrichedAttribute;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Queries\RecordFactsQuery;

final readonly class AttributesAutofill
{
    public const int MAX_TEXT = 2000;

    public const int MAX_SOURCES = 10;

    public const int MAX_REASONING = 500;

    public const int MAX_NEW_OPTIONS = 5;

    public const int MAX_OPTION_NAME = 50;

    // Only Anthropic takes the search and page read caps; laravel/ai sends no cap to OpenAI and drops its page reads.
    private const string WEB_PROVIDER = Lab::Anthropic->value;

    public function __construct(private AiCredits $credits, private RecordFactsQuery $facts, private OpenValueQuery $openValues) {}

    public static function allowed(?string $workspaceId): bool
    {
        $workspace = self::workspace($workspaceId);

        return $workspace instanceof Workspace && resolve(Entitlements::class)->allowsAutofill($workspace);
    }

    public static function supports(?string $entityType, ?string $type, ?string $code = null): bool
    {
        return EnrichmentKind::forEntityType((string) $entityType) instanceof EnrichmentKind
            && AutofillType::for(CustomAttributeType::tryFrom((string) $type)) !== []
            && ! in_array($code, EnrichmentKind::targets(), true);
    }

    public static function offers(CustomAttribute $attribute): bool
    {
        return self::supports($attribute->entity_type, $attribute->type, $attribute->code) && ! EnrichedAttribute::marks($attribute)
            && $attribute->settings->encrypted !== true;
    }

    /** @return list<AutofillType> */
    public static function typesFor(CustomAttribute $attribute): array
    {
        return self::types(self::workspace((string) $attribute->tenant_id), (string) $attribute->type, AutofillSetting::of($attribute)->type);
    }

    // A Web agent attribute keeps its type while the web is off, so its form still saves; its runs refuse instead.
    /** @return list<AutofillType> */
    public static function types(?Workspace $workspace, ?string $type, ?AutofillType $current = null): array
    {
        $web = $current === AutofillType::WebAgent || self::webAvailable($workspace);

        return array_values(array_filter(
            AutofillType::for(CustomAttributeType::tryFrom((string) $type)),
            static fn (AutofillType $case): bool => $case !== AutofillType::WebAgent || $web,
        ));
    }

    public static function fills(CustomAttribute $attribute): bool
    {
        return $attribute->active && self::offers($attribute) && AutofillSetting::of($attribute)->on();
    }

    public static function webAvailable(?Workspace $workspace): bool
    {
        return $workspace instanceof Workspace && $workspace->ai_settings->webSearch
            && (string) config('enrichment.autofill.provider') === self::WEB_PROVIDER;
    }

    public static function runnable(?Workspace $workspace, CustomAttribute $attribute): bool
    {
        return AutofillSetting::of($attribute)->type !== AutofillType::WebAgent || self::webAvailable($workspace);
    }

    public function model(): string
    {
        return Ai::textProvider($this->provider())->cheapestTextModel();
    }

    public function price(Workspace $workspace, CustomAttribute $attribute): int
    {
        $type = AutofillSetting::of($attribute)->type;

        return $type instanceof AutofillType && resolve(Entitlements::class)->metersCredits($workspace)
            ? $type->credits()
            : 0;
    }

    public function quote(Workspace $workspace, CustomAttribute $attribute, int $records): int
    {
        return $this->price($workspace, $attribute) * $records;
    }

    public function reserve(Workspace $workspace, User $user, CustomAttribute $attribute, Enrichment $row): bool
    {
        return $this->credits->reserve($workspace, $user, $this->price($workspace, $attribute), $this->chargeKey($row));
    }

    public function release(Enrichment $row): void
    {
        $this->releaseAttempt($row->workspace_id, $row->id, $row->attempt);
    }

    // A row deleted while it waited leaves only its job, which carries the attempt that holds the price.
    public function releaseAttempt(string $workspaceId, string $rowId, int $attempt): void
    {
        $workspace = Workspace::query()->find($workspaceId);
        if ($workspace instanceof Workspace) {
            $this->credits->release($workspace, $this->attemptKey($rowId, $attempt));
        }
    }

    // Deleting a record or an attribute deletes its rows, so a waiting row gives its hold back first.
    /** @param iterable<Enrichment> $rows */
    public function releaseWaiting(iterable $rows): void
    {
        foreach ($rows as $row) {
            if ($row->kind === EnrichmentKind::AttributesAutofill && $row->status === EnrichmentStatus::Queued) {
                $this->release($row);
            }
        }
    }

    public function open(?Enrichment $row, Model $record, CustomAttribute $attribute): bool
    {
        if (! $record instanceof People && ! $record instanceof Company) {
            return false;
        }

        $last = $row instanceof Enrichment ? $this->last($row) : null;

        return $this->openValues->open($record, $attribute)
            || ($last !== null && $this->openValues->holds($record, $attribute, $last['after'], WriteSource::Ai));
    }

    /** @return array<string, mixed> */
    public function fill(Enrichment $row, Model $record, CustomAttribute $attribute, User $actor): array
    {
        $workspace = Workspace::query()->findOrFail($row->workspace_id);
        $record->load('customAttributeValues.customAttribute');
        if ((! $record instanceof People && ! $record instanceof Company) || ! $this->open($row, $record, $attribute)) {
            $this->credits->release($workspace, $this->chargeKey($row));

            return ['status' => EnrichmentStatus::NoMatch, 'error' => 'filled'];
        }

        if (! self::runnable($workspace, $attribute)) {
            $this->credits->release($workspace, $this->chargeKey($row));

            return ['status' => EnrichmentStatus::Failed, 'error' => 'web'];
        }

        $setting = AutofillSetting::of($attribute);
        $response = $this->ask($record, $attribute, $setting, $setting->type === AutofillType::WebAgent);
        $answer = $response instanceof StructuredAgentResponse ? $response->structured : [];
        if (AutofillType::charges(CustomAttributeType::from($attribute->type), $answer['value'] ?? null)) {
            $usage = $response->usage;
            $this->credits->charge($workspace, $actor, $this->price($workspace, $attribute), $response->meta->model ?: $this->model(), $usage->uncachedInputTokens(), $usage->outputTokens, $this->countSearches($response), $this->chargeKey($row));
        } else {
            $this->credits->release($workspace, $this->chargeKey($row));
        }

        [$value, $created] = $this->answer($record, $attribute, $setting, $answer['value'] ?? null);

        $written = $value === null && $created === [] ? false : $this->write($row, $record, $attribute, $actor, [$value, $created], $answer);

        return ['status' => $written ? EnrichmentStatus::Applied : EnrichmentStatus::NoMatch, 'error' => null, 'looked_up_at' => now()];
    }

    /** @return array<string, mixed>|null */
    public function last(Enrichment $row): ?array
    {
        $entries = array_filter($row->writtenEntries(), static fn (array $entry): bool => ($entry['rule'] ?? null) === 'ai');

        return $entries === [] ? null : end($entries);
    }

    private function chargeKey(Enrichment $row): string
    {
        return $this->attemptKey($row->id, $row->attempt);
    }

    private function attemptKey(string $rowId, int $attempt): string
    {
        return "autofill-{$rowId}-{$attempt}";
    }

    private static function workspace(?string $workspaceId): ?Workspace
    {
        $current = resolve(CurrentWorkspace::class)->get();

        return match (true) {
            $workspaceId === null => null,
            $current?->getKey() === $workspaceId => $current,
            default => Workspace::query()->find($workspaceId),
        };
    }

    private function provider(): string
    {
        return (string) config('enrichment.autofill.provider');
    }

    private function ask(Model $record, CustomAttribute $attribute, AutofillSetting $setting, bool $web): AgentResponse
    {
        $facts = $this->facts->for($record, $attribute, $setting->variables(), every: $setting->readsEveryAttribute());
        $labels = $this->facts->variables($attribute);
        foreach ($setting->fallbacks() as $path => $fallback) {
            if (isset($labels[$path]) && ! isset($facts[$labels[$path]])) {
                $facts[$labels[$path]] = $fallback;
            }
        }

        $lines = implode("\n", array_map(
            static fn (string $label, string $value): string => self::escapePromptLine($label).': '.self::escapePromptLine($value),
            array_keys($facts),
            $facts,
        ));
        $instruction = preg_replace_callback(AutofillSetting::VARIABLE, static fn (array $match): string => isset($labels[$match[1]]) ? "[{$labels[$match[1]]}]" : $match[0], (string) $setting->prompt);
        $entity = $record instanceof Company ? 'company' : 'person';
        $type = CustomAttributeType::from($attribute->type);
        $options = array_values($attribute->options->pluck('name')->filter(static fn (mixed $name): bool => is_string($name))->all());
        $kind = $setting->type ?? AutofillType::PromptCompletion;
        $name = self::escapePromptLine((string) $attribute->name);
        $description = filled($attribute->settings->description) ? '<description>'.self::escapePromptLine((string) $attribute->settings->description)."</description>\n" : '';

        return new AutofillAgent($type, $options, $web, $kind, $kind === AutofillType::Classify && $setting->newOptions)->prompt(
            "<attribute>{$name} ({$type->value}) on a {$entity}</attribute>\n"
            .$description
            ."<instruction>{$instruction}</instruction>\n<record>\n{$lines}\n</record>",
            provider: $this->provider(),
        );
    }

    private static function escapePromptLine(string $text): string
    {
        $singleLine = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', trim($text)) ?? '';

        return str_replace(['<', '>'], ['&lt;', '&gt;'], $singleLine);
    }

    private function countSearches(AgentResponse $response): int
    {
        return $response->steps
            ->flatMap(static fn (Step $step): array => $step->providerToolCalls)
            ->filter(static fn (ProviderToolCall $call): bool => ($call->type === 'server_tool_use' && ($call->data['name'] ?? null) === 'web_search')
                || ($call->type === 'web_search_call' && ($call->data['action']['type'] ?? null) === 'search'))
            ->count();
    }

    /** @return array{mixed, list<string>} */
    private function answer(People|Company $record, CustomAttribute $attribute, AutofillSetting $setting, mixed $answer): array
    {
        $type = CustomAttributeType::from($attribute->type);
        if (! in_array($type, [CustomAttributeType::SELECT, CustomAttributeType::MULTI_SELECT], true)) {
            return [$this->valid($record, $attribute, $this->value($type, $answer)), []];
        }

        $raw = array_values(array_filter(array_map(
            static fn (mixed $item): string => is_string($item) ? trim($item) : '',
            is_array($answer) ? $answer : [$answer],
        ), static fn (string $item): bool => $item !== ''));
        $known = $this->options($attribute, $raw);
        $new = [];
        if ($setting->newOptions && $setting->type === AutofillType::Classify) {
            $seen = array_flip(array_map(mb_strtolower(...), $attribute->options->pluck('name')->all()));
            foreach ($raw as $item) {
                if (isset($seen[mb_strtolower($item)])) {
                    continue;
                }

                $truncated = Str::limit($item, self::MAX_OPTION_NAME, '');
                $key = mb_strtolower($truncated);
                if (! isset($seen[$key])) {
                    $seen[$key] = true;
                    $new[] = $truncated;
                }
            }

            $new = array_slice($new, 0, self::MAX_NEW_OPTIONS);
        }

        return $type === CustomAttributeType::SELECT
            ? [$known[0] ?? null, $known === [] ? array_slice($new, 0, 1) : []]
            : [$known === [] ? null : $known, $new];
    }

    private function value(CustomAttributeType $type, mixed $answer): mixed
    {
        return match ($type) {
            CustomAttributeType::TEXT, CustomAttributeType::TEXTAREA => is_string($answer) && trim($answer) !== '' && mb_strlen(trim($answer)) <= self::MAX_TEXT ? trim($answer) : null,
            CustomAttributeType::NUMBER => is_int($answer) || (is_float($answer) && floor($answer) === $answer) ? (int) $answer : null,
            CustomAttributeType::CURRENCY => is_int($answer) || is_float($answer) ? (float) $answer : null,
            default => null,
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

    /**
     * @param  array{mixed, list<string>}  $answered
     * @param  array<array-key, mixed>  $answer
     */
    private function write(Enrichment $row, People|Company $record, CustomAttribute $attribute, User $actor, array $answered, array $answer): bool
    {
        return DB::transaction(function () use ($row, $record, $attribute, $actor, $answered, $answer): bool {
            // Shared, so value writes elsewhere go on; first, because a delete locks the attribute before cascading to the rows.
            // Rows go before the record, in the order every other enrichment writer takes them.
            // Exclusive only when the answer names new options, so two answers cannot both create one past the cap.
            $attributes = CustomAttribute::query()->withoutGlobalScopes()->whereKey($attribute->getKey());
            $current = ($answered[1] === [] ? $attributes->sharedLock() : $attributes->lockForUpdate())->first();
            $locked = Enrichment::query()->forRecord($record)->whereKey($row->getKey())->lockForUpdate()->first();
            if (! $current instanceof CustomAttribute || ! self::fills($current) || ! self::allowed($row->workspace_id) || ! $locked instanceof Enrichment) {
                return false;
            }

            $fresh = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->first();
            if (! $fresh instanceof People && ! $fresh instanceof Company) {
                return false;
            }

            $fresh->setRelation('customAttributeValues', $fresh->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
            if (! $this->open($locked, $fresh, $attribute)) {
                return false;
            }

            $currentSetting = AutofillSetting::of($current);
            $newNames = $currentSetting->newOptions && $currentSetting->type === AutofillType::Classify ? $answered[1] : [];
            $value = $this->withCreatedOptions($current, $answered[0], $newNames);
            if ($value === null) {
                return false;
            }

            $previous = $this->last($locked);
            $before = blank(self::normalized($fresh->getCustomAttributeValue($attribute))) ? null : $previous['before'] ?? null;
            $confidence = is_numeric($answer['confidence'] ?? null) ? round(min(1, max(0, (float) $answer['confidence'])), 2) : null;
            $reasoning = is_string($answer['reasoning'] ?? null) && trim($answer['reasoning']) !== '' ? Str::limit(trim($answer['reasoning']), self::MAX_REASONING) : null;
            $sources = $this->sources($answer['sources'] ?? null);
            CurrentSource::during(CreationSource::AI, static fn (): bool => CustomAttributes::writing(WriteSource::Ai, static fn (): bool => $fresh->update(
                CustomAttributeMerger::merge($fresh, ['custom_attributes' => [$attribute->code => $value]]),
            ), $actor, $confidence, $reasoning, $sources));
            $locked->update(['written' => [...$locked->writtenEntries(), [
                'target' => $attribute->code, 'before' => $before, 'after' => $value, 'rule' => 'ai', 'at' => now()->toIso8601ZuluString(),
                'candidate' => null, 'confidence' => $confidence, 'sources' => $sources,
            ]]]);

            return true;
        });
    }

    /** @param list<string> $names */
    private function withCreatedOptions(CustomAttribute $attribute, mixed $value, array $names): mixed
    {
        $type = CustomAttributeType::from($attribute->type);
        if (! in_array($type, [CustomAttributeType::SELECT, CustomAttributeType::MULTI_SELECT], true)) {
            return $value;
        }

        $options = $attribute->options()->get();
        $liveIds = array_map(strval(...), $options->modelKeys());
        $kept = $type === CustomAttributeType::SELECT
            ? ($value !== null && in_array((string) $value, $liveIds, true) ? $value : null)
            : array_values(array_filter(is_array($value) ? $value : [], static fn (mixed $id): bool => in_array((string) $id, $liveIds, true)));

        $byName = $options->keyBy(static fn (CustomAttributeOption $option): string => mb_strtolower($option->name));
        $room = max(0, CustomAttributeDefinitionValidator::maxOptions() - $options->count());
        $order = (int) $options->max('sort_order');
        $ids = [];
        foreach ($names as $name) {
            $key = mb_strtolower($name);
            $existing = $byName->get($key);
            if ($existing instanceof CustomAttributeOption) {
                $ids[] = $existing->getKey();
            } elseif ($room > 0) {
                $created = $attribute->options()->create(['name' => $name, 'tenant_id' => $attribute->tenant_id, 'sort_order' => ++$order]);
                $byName->put($key, $created);
                $ids[] = $created->getKey();
                $room--;
            }
        }

        if ($type === CustomAttributeType::SELECT) {
            return $kept ?? $ids[0] ?? null;
        }

        $merged = array_values(array_unique([...$kept, ...$ids]));

        return $merged === [] ? null : $merged;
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
