<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use App\Models\User;
use App\Models\Workspace;
use App\Rules\ValidCustomAttributes;
use App\Support\CustomAttributes\CustomAttributeInput;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Services\HtmlSanitizerService;
use Relaticle\Sequences\Queries\RecordChangesQuery;
use Relaticle\Sequences\Queries\StageOptionsQuery;
use Relaticle\Sequences\Queries\VariableValuesQuery;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
final class Definition extends Data
{
    public const int MAX_STEPS = 50;

    public const int MAX_WAIT_DAYS = 365;

    /** @var list<string> */
    private const array STEP_KEYS = ['id', 'kind', 'title', 'gap', 'unit', 'mode', 'policy', 'assignee_id', 'notes', 'subject', 'body', 'variables', 'entity', 'changes', 'attachments', 'prompts'];

    /** @var list<string> the wordings of the unsubscribe link */
    public const array UNSUBSCRIBE = ['default', 'short', 'polite', 'person'];

    public const int MAX_ATTACHMENTS = 10;

    public const int MAX_PROMPTS = 5;

    /** @var list<string> */
    public const array PROMPT_LENGTHS = ['sentence', 'paragraph'];

    // What a recipient would see: an image, or something left after tags, spaces and non-breaking spaces.
    private const string SHOWS_TEXT = '/^(?:\s|&nbsp;|&#160;|\x{00A0}|<(?!img\b)[^>]*>)*+(?!$)/u';

    /**
     * @param  list<Step>  $steps
     * @param  list<int>  $days
     * @param  list<string>  $exitStages
     */
    public function __construct(
        #[DataCollectionOf(Step::class)]
        public readonly array $steps = [],
        public readonly array $days = [1, 2, 3, 4, 5],
        public readonly string $startsAt = '09:00',
        public readonly string $endsAt = '17:00',
        public readonly string $timezone = 'UTC',
        public readonly bool $exitOnMeeting = false,
        public readonly array $exitStages = [],
        public readonly ?Trigger $trigger = null,
        public readonly bool $oneConversation = true,
        public readonly bool $signature = true,
        public readonly string $unsubscribe = 'default',
    ) {}

    public function isUnattended(): bool
    {
        return array_any($this->steps, static fn (Step $step): bool => $step->isUnattended());
    }

    public function sendsMail(): bool
    {
        return array_any($this->steps, static fn (Step $step): bool => $step->isUnattended() && ! $step->isRecordStep());
    }

    public function needsRecipient(): bool
    {
        return array_any($this->steps, static fn (Step $step): bool => $step->kind === 'email');
    }

    /** @param array<string, mixed> $input */
    public static function checked(array $input, Workspace $workspace, bool $publishing = false, ?User $author = null): self
    {
        $steps = is_array($input['steps'] ?? null) ? $input['steps'] : [];
        foreach ($steps as $index => $step) {
            SequenceOperation::refuseUnknown(is_array($step) ? $step : [], self::STEP_KEYS, "steps.$index.");
        }
        $assigned = array_filter(array_column($steps, 'assignee_id'), is_string(...));
        $members = $assigned === [] ? [] : User::query()->memberOf($workspace)->whereKey($assigned)->modelKeys();
        $stages = blank($input['exit_stages'] ?? null) ? [] : array_keys(resolve(StageOptionsQuery::class)->names($workspace));

        $validator = Validator::make($input, [
            'steps' => [$publishing ? 'required' : 'present', 'array', 'list', 'max:'.self::MAX_STEPS],
            'steps.*' => ['array:'.implode(',', self::STEP_KEYS)],
            'steps.*.id' => ['required', 'ulid', 'distinct:ignore_case'],
            'steps.*.kind' => ['required', Rule::in(array_keys(Step::ICONS))],
            'steps.*.title' => ['required', 'string', 'max:255'],
            'steps.*.notes' => ['nullable', 'string', 'max:10000'],
            ...self::contentRules(),
            'steps.*.entity' => ['nullable', Rule::in(Step::ENTITIES), 'prohibited_unless:steps.*.kind,update'],
            'steps.*.changes' => ['array:name,custom_attributes', 'prohibited_unless:steps.*.kind,update'],
            'steps.*.changes.name' => ['sometimes', 'required', 'string', 'max:255'],
            'steps.*.changes.custom_attributes' => ['array'],
            'steps.*.gap' => ['sometimes', 'required', 'integer', 'between:0,'.self::MAX_WAIT_DAYS],
            'steps.*.unit' => ['sometimes', 'required', Rule::in(Step::UNITS)],
            'steps.*.mode' => ['sometimes', 'required', Rule::in(Step::MODES)],
            'steps.*.policy' => ['sometimes', 'required', Rule::in(Step::POLICIES)],
            'steps.*.assignee_id' => ['nullable', 'ulid', Rule::in($members)],
            'days' => ['required', 'array', 'list', 'max:7'],
            'days.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'timezone' => ['required', 'timezone'],
            'exit_on_meeting' => ['boolean'],
            'exit_stages' => ['array', 'list'],
            'exit_stages.*' => ['required', 'string', 'distinct', Rule::in($stages)],
            'one_conversation' => ['boolean'],
            'signature' => ['boolean'],
            'unsubscribe' => ['string', Rule::in(self::UNSUBSCRIBE)],
        ], self::messages($steps));

        $opener = ($input['one_conversation'] ?? true) ? Conversation::opener($steps) : null;
        foreach ($steps as $index => $step) {
            $validator->addRules(self::modeRules($index, is_array($step) ? $step : [], $publishing, $opener !== null && $index > $opener));
        }
        $data = $validator->validate();

        $data['days'] = array_map(intval(...), $data['days']);
        sort($data['days']);
        $data['exit_on_meeting'] = (bool) ($data['exit_on_meeting'] ?? false);
        $data['one_conversation'] = (bool) ($data['one_conversation'] ?? true);
        $data['signature'] = (bool) ($data['signature'] ?? true);
        $data['exit_stages'] = array_values($data['exit_stages'] ?? []);
        sort($data['exit_stages']);
        $data['steps'] = self::personalized(self::settled($data['steps'] ?? [], $workspace, $publishing), $workspace, $publishing);
        $data['trigger'] = Trigger::checked($input['trigger'] ?? null, $workspace, $author);

        return self::from($data);
    }

    /** @return array<string, list<string>> */
    private static function contentRules(): array
    {
        return [
            'steps.*.subject' => ['nullable', 'string', 'max:255', 'not_regex:/\v/', 'prohibited_unless:steps.*.kind,email'],
            'steps.*.body' => ['nullable', 'string', 'max:'.Step::BODY_MAX_LENGTH, 'prohibited_unless:steps.*.kind,email,note'],
            'steps.*.variables' => ['array'],
            'steps.*.attachments' => ['array', 'list', 'max:'.self::MAX_ATTACHMENTS, 'prohibited_unless:steps.*.kind,email'],
            'steps.*.attachments.*' => ['array:path,name,size'],
            'steps.*.attachments.*.path' => ['required', 'string', 'max:255'],
            'steps.*.attachments.*.name' => ['required', 'string', 'max:255'],
            'steps.*.attachments.*.size' => ['required', 'integer', 'min:0'],
            'steps.*.prompts' => ['array', 'list', 'max:'.self::MAX_PROMPTS, 'prohibited_unless:steps.*.kind,email'],
            'steps.*.prompts.*' => ['array:id,instruction,length'],
            'steps.*.prompts.*.id' => ['required', 'ulid', 'distinct:ignore_case'],
            'steps.*.prompts.*.instruction' => ['required', 'string', 'max:1000'],
            'steps.*.prompts.*.length' => ['required', 'in:'.implode(',', self::PROMPT_LENGTHS)],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return list<array<string, mixed>>
     */
    private static function settled(array $steps, Workspace $workspace, bool $publishing): array
    {
        foreach ($steps as $index => $step) {
            $steps[$index]['assignee_id'] = blank($step['assignee_id'] ?? null) ? null : $step['assignee_id'];
            $steps[$index]['notes'] = (string) ($step['notes'] ?? '');
            if (Step::writesRecord($step['kind'])) {
                $steps[$index]['mode'] = 'automatic';
            }
            if ($step['kind'] === 'update') {
                $changes = self::changes($step, $index, $workspace);
                throw_if($publishing && $changes === [], ValidationException::withMessages(["steps.$index.changes" => __('sequences::record.no_changes', ['position' => $index + 1])]));
                $steps[$index]['changes'] = $changes;
            }
        }

        return $steps;
    }

    /**
     * @param  array<array-key, mixed>  $step
     * @return array<string, list<string>>
     */
    private static function modeRules(int $index, array $step, bool $publishing, bool $continues): array
    {
        $kind = $step['kind'] ?? null;
        if ($kind === 'note') {
            return ["steps.$index.mode" => ['in:automatic'], "steps.$index.body" => $publishing ? ['required', 'regex:'.self::SHOWS_TEXT] : []];
        }
        if ($kind === 'update') {
            return ["steps.$index.mode" => ['in:automatic'], "steps.$index.entity" => ['required'], "steps.$index.changes" => $publishing ? ['required'] : []];
        }
        if ($kind !== 'email') {
            return ["steps.$index.mode" => ['in:reminder']];
        }

        return $publishing && in_array($step['mode'] ?? 'reminder', ['draft', 'automatic'], true)
            ? [...($continues ? [] : ["steps.$index.subject" => ['required']]), "steps.$index.body" => ['required', 'regex:'.self::SHOWS_TEXT]]
            : [];
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array{name?: string, custom_attributes?: array<string, mixed>}
     */
    private static function changes(array $step, int $index, Workspace $workspace): array
    {
        $changes = Arr::only($step['changes'] ?? [], ['name', 'custom_attributes']);
        $values = array_map(static fn (mixed $value): mixed => in_array($value, ['', []], true) ? null : $value, $changes['custom_attributes'] ?? []);
        if ($values === []) {
            return Arr::only($changes, ['name']);
        }
        $entity = (string) $step['entity'];
        $fields = resolve(RecordChangesQuery::class)->fields($workspace->id, $entity);
        $refuse = static fn (string $message): ValidationException => ValidationException::withMessages(["steps.$index.changes" => $message]);
        $unknown = array_diff(array_keys($values), $fields->keys()->all());
        throw_if($unknown !== [], $refuse(__('sequences::record.unknown_field', ['field' => implode(', ', $unknown), 'position' => $index + 1])));
        try {
            $values = resolve(CustomAttributeInput::class)->normalize($workspace->id, $entity, $values, definitions: $fields);
            Validator::make(['custom_attributes' => $values], new ValidCustomAttributes($workspace->id, $entity, definitions: $fields)->toRules($values))->validate();
        } catch (ValidationException $error) {
            throw $refuse(__('sequences::record.invalid_value', ['reason' => (string) Arr::first(Arr::flatten($error->errors())), 'position' => $index + 1]));
        }

        return [...$changes, 'custom_attributes' => $values];
    }

    /**
     * @param  array<array-key, mixed>  $steps
     * @return array<string, string>
     */
    private static function messages(array $steps): array
    {
        $notes = [];
        foreach ($steps as $index => $step) {
            if (is_array($step) && ($step['kind'] ?? null) === 'note') {
                $notes["steps.$index.body.required"] = $notes["steps.$index.body.regex"] = __('sequences::record.note_empty');
            }
        }

        return [
            ...$notes,
            'steps.*.entity.*' => __('sequences::record.invalid_entity'),
            'steps.*.changes.required' => __('sequences::record.no_changes'),
            'steps.*.changes.*' => __('sequences::record.invalid_changes'),
            'steps.*.prompts.*' => $prompts = __('sequences::writing.invalid', ['max' => self::MAX_PROMPTS]),
            'steps.*.prompts.*.*' => $prompts,
            'steps.*.mode.*' => __('sequences::authority.invalid_mode'),
            'steps.*.subject.required' => __('sequences::authority.invalid_content'),
            'steps.*.body.required' => __('sequences::authority.invalid_content'),
            'steps.*.body.regex' => __('sequences::authority.invalid_content'),
            'steps.required' => __('sequences::editor.empty'),
            'steps.*.assignee_id.in' => __('sequences::editor.invalid_member'),
            'steps.*.title.required' => __('sequences::editor.invalid_title'),
            'steps.*.gap.*' => __('sequences::editor.invalid_gap'),
            'steps.*.subject.*' => __('sequences::variables.invalid_subject'),
            'steps.*.body.*' => __('sequences::variables.invalid_body'),
            'days.required' => __('sequences::editor.invalid_days'),
            'ends_at.after' => __('sequences::editor.invalid_hours'),
            'exit_stages.*' => __('sequences::editor.invalid_stage'),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return list<array<string, mixed>>
     */
    private static function personalized(array $steps, Workspace $workspace, bool $publishing): array
    {
        $catalog = null;
        $earlier = [];
        foreach ($steps as $index => $step) {
            $subject = trim((string) ($step['subject'] ?? ''));
            $body = self::paragraphs((string) ($step['body'] ?? ''));
            $pins = [];
            if ($subject !== '' || $body !== '') {
                $body = resolve(HtmlSanitizerService::class)->sanitizeRichText($body, storedImages: $step['kind'] === 'email');
                $catalog ??= resolve(VariableValuesQuery::class)->catalog($workspace);
                $written = array_map(static fn (string $id): string => "ai.$id", array_column($step['prompts'] ?? [], 'id'));
                $pins = self::pins($subject, $body, $index, $catalog, [...$earlier, ...$written]);
            }
            // The instruction of a block that was removed from the text goes with it.
            $prompts = array_values(array_filter($step['prompts'] ?? [], static fn (array $prompt): bool => str_contains($body, "ai.{$prompt['id']}")));
            // Nobody reads an automatic email before it leaves, so it cannot hold a text that AI writes.
            throw_if($publishing && $prompts !== [] && ($step['mode'] ?? null) === 'automatic',
                ValidationException::withMessages(["steps.$index.mode" => __('sequences::writing.automatic', ['position' => $index + 1])]));
            $steps[$index] = [...$step, 'subject' => $subject, 'body' => $body, 'variables' => $pins, 'prompts' => $prompts];
            $earlier[] = "step.{$step['id']}.result";
            $earlier[] = "step.{$step['id']}.date";
        }

        return $steps;
    }

    private static function paragraphs(string $body): string
    {
        if (trim($body) === '' || $body !== strip_tags($body)) {
            return $body;
        }

        return implode('', array_map(
            static fn (string $part): string => '<p>'.preg_replace('/\R/u', '<br>', e(trim($part), false)).'</p>',
            preg_split('/\R{2,}/u', trim($body)) ?: [],
        ));
    }

    /**
     * @param  array<string, Variable>  $catalog
     * @param  list<string>  $earlier
     * @return list<array{path: string, id: string}>
     */
    private static function pins(string $subject, string $body, int $index, array $catalog, array $earlier): array
    {
        $refuse = static fn (string $key, array $replace = []): ValidationException => ValidationException::withMessages([
            "steps.$index.body" => __('sequences::variables.'.$key, [...$replace, 'position' => $index + 1]),
        ]);
        if (preg_match('/<[^>]*\{\{[^>]*>/', $body) === 1) {
            throw $refuse('in_markup');
        }
        $text = $subject.' '.$body;
        preg_match_all(Variable::BRACED, $text, $braced);
        foreach ($braced[0] as $piece) {
            if (preg_match(Variable::TOKEN, $piece, $match) !== 1 || $match[0] !== $piece) {
                throw $refuse('not_variable', ['text' => Str::limit(strip_tags($piece), 60)]);
            }
        }
        $pins = [];
        foreach (Variable::tokens($text) as $token) {
            $path = $token['path'];
            $known = $catalog[$path] ?? null;
            throw_if(str_starts_with($path, 'ai.') && ($token['fallback'] !== '' || str_contains($subject, $path)),
                ValidationException::withMessages(["steps.$index.body" => __('sequences::writing.body_only', ['position' => $index + 1])]));
            if (! $known && ! in_array($path, $earlier, true)) {
                throw $refuse('unknown', ['variable' => '{{'.$path.'}}']);
            }
            if ($token['fallback'] !== '' && $known && ! $known->fallback) {
                throw $refuse('no_fallback', ['variable' => '{{'.$path.'}}']);
            }
            if (mb_strlen($token['fallback']) > Variable::FALLBACK_MAX_LENGTH) {
                throw ValidationException::withMessages(["steps.$index.body" => __('validation.max.string', [
                    'attribute' => __('sequences::variables.fallback'), 'max' => Variable::FALLBACK_MAX_LENGTH,
                ])]);
            }
            if ($known?->attributeId) {
                $pins[$path] = ['path' => $path, 'id' => $known->attributeId];
            }
        }

        return array_values($pins);
    }
}
