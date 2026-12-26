<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use App\Data\ListQuery;
use App\Enums\CrmEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class SequenceOperation
{
    public const string LIST = 'list_sequences';

    public const string GET = 'get_sequence';

    public const string SAVE = 'save_sequence';

    public const string PUBLISH = 'publish_sequence';

    public const string PREVIEW = 'preview_enrollment';

    public const string ENROLL = 'enroll_records';

    public const string RUNS = 'list_sequence_runs';

    public const string COMMAND = 'update_sequence_run';

    public const string REPORT = 'get_sequence_report';

    public const string MANAGE = 'manage_sequences';

    /** @var list<string> */
    public const array WRITES = [self::SAVE, self::PUBLISH, self::ENROLL, self::COMMAND, self::MANAGE];

    /** @var list<string> */
    public const array COMMANDS = ['sent', 'completed', 'contacted', 'skipped', 'paused', 'resumed', 'stopped', 'reassigned', 'opted_out'];

    /** @var list<string> */
    public const array MANAGES = ['duplicated', 'archived', 'restored', 'deleted'];

    /** @var list<string> */
    public const array STATUSES = ['draft', 'on', 'off', 'archived'];

    /** @var list<string> */
    public const array SORTS = ['name', 'created_at', 'last_activity', 'in_progress'];

    /** @var list<string> the commands that name when they happened, besides the logged outcomes */
    private const array DATED = ['contacted', 'resumed'];

    /** @var list<string> */
    private const array ENROLL_ONLY = ['version_id', 'preview_at', 'approval'];

    public const int MAX_RECORDS = 25;

    public const int PREVIEW_LEAD_SECONDS = 60;

    public const int PREVIEW_MAX_AGE_SECONDS = 3600;

    /** @var list<string> */
    public const array DUE = ['today', 'overdue', 'upcoming'];

    public function __construct(public string $operation) {}

    public function isWrite(): bool
    {
        return in_array($this->operation, self::WRITES, true);
    }

    /** @return list<string> */
    public function abilities(): array
    {
        return match ($this->operation) {
            self::SAVE => ['read', 'create', 'update'],
            self::PUBLISH, self::COMMAND => ['read', 'update'],
            self::ENROLL => ['read', 'create'],
            self::MANAGE => ['read', 'create', 'update', 'delete'],
            default => ['read'],
        };
    }

    /** @return array<string, mixed> */
    public function input(mixed $data): array
    {
        $page = ['page' => 'integer|between:1,'.ListQuery::MAX_PAGE, 'per_page' => 'integer|between:1,'.self::MAX_RECORDS];
        // The report query checks its own filters, so each fails under its own name.
        $filters = array_fill_keys(SequenceReportQuery::FILTERS, 'sometimes');
        $rules = match ($this->operation) {
            self::LIST => [...$page, 'search' => 'string|max:255', 'status' => Rule::in(self::STATUSES), 'author_id' => 'ulid', 'favorite' => 'boolean',
                'sort' => Rule::in(self::SORTS), 'direction' => Rule::in(['asc', 'desc'])],
            self::GET => ['sequence_id' => 'required|ulid'],
            self::RUNS => [...$page, 'sequence_id' => 'ulid', 'enrollment_id' => 'ulid', 'target_id' => 'ulid', 'due' => Rule::in(self::DUE), ...$filters],
            self::REPORT => ['sequence_id' => 'required|ulid', ...$filters, 'from' => 'date_format:Y-m-d', 'to' => 'date_format:Y-m-d|after_or_equal:from'],
            default => ['records' => 'required|array|list|min:1|max:'.self::MAX_RECORDS],
        };

        return $this->checked($data, $rules);
    }

    /** @return array<string, mixed> */
    public function record(mixed $row, bool $proposal = false): array
    {
        $revision = ['revision' => 'required|integer|min:0'];
        $request = $proposal ? [] : ['request_id' => 'required|string|max:255'];
        $dated = implode(',', [...array_filter(self::COMMANDS, static fn (string $command): bool => new StepOutcome($command)->attempted()), ...self::DATED]);
        // A preview returns these for the enroll call, and the same record may come back to be previewed again.
        $row = $this->operation === self::PREVIEW && is_array($row) ? Arr::except($row, self::ENROLL_ONLY) : $row;
        $rules = match ($this->operation) {
            self::SAVE => [...$revision, 'name' => 'required|string|max:'.Sequence::NAME_MAX_LENGTH, 'sequence_id' => 'ulid',
                'steps' => 'array|list', 'days' => 'array|list', 'starts_at' => 'string', 'ends_at' => 'string', 'timezone' => 'string',
                'exit_on_meeting' => 'boolean:strict', 'exit_stages' => 'array|list', 'trigger' => 'nullable|array',
                'description' => 'nullable|string|max:'.Sequence::DESCRIPTION_MAX_LENGTH, 'one_conversation' => 'boolean:strict', 'signature' => 'boolean:strict', 'unsubscribe' => 'string'],
            self::PUBLISH => [...$revision, 'sequence_id' => $proposal ? 'required|string' : 'required|ulid',
                'publish' => 'boolean:strict', 'accept_starts' => 'required_if:publish,false|boolean:strict'],
            self::PREVIEW, self::ENROLL => ['sequence_id' => 'required|ulid',
                'source_type' => ['required', Rule::enum(CrmEntity::class)],
                'source_id' => 'required|ulid', 'target' => 'string', 'recipient_id' => 'ulid', 'address' => 'nullable|string|max:255',
                'owner_id' => 'ulid', 'restart_after' => 'ulid', 'overrides' => 'array', 'mailbox_id' => 'ulid', 'starts_on' => 'date_format:Y-m-d',
                ...($this->operation === self::ENROLL ? [...$request, 'version_id' => 'required|ulid',
                    'preview_at' => 'required|integer|between:1,'.(now()->getTimestamp() + self::PREVIEW_LEAD_SECONDS),
                    ...($proposal ? [] : ['approval' => 'required|string|size:64'])] : [])],
            self::COMMAND => [...$revision, ...$request, 'enrollment_id' => 'required|ulid', 'step_id' => 'required|ulid',
                'command' => ['required', 'string', Rule::in(self::COMMANDS)], 'assignee_id' => 'required_if:command,reassigned|ulid',
                'reason' => 'required_if:command,paused,stopped|string|max:255',
                'at' => ['required_if:command,'.$dated, 'date', 'regex:/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(Z|[+-]\d\d:\d\d)$/D']],
            self::MANAGE => [...$revision, ...$request, 'sequence_id' => 'required|ulid',
                'command' => ['required', 'string', Rule::in(self::MANAGES)], 'stop_runs' => 'boolean:strict'],
            default => throw new InvalidArgumentException("[{$this->operation}] takes no records."),
        };

        return $this->checked($row, $rules);
    }

    /**
     * @param  array<array-key, mixed>  $records
     * @param  Closure(array<string, mixed>): array<string, mixed>  $apply
     * @return list<array<string, mixed>>
     */
    public function each(array $records, Closure $apply): array
    {
        $results = [];

        foreach ($records as $record) {
            try {
                $results[] = $apply($this->record($record));
            } catch (ValidationException|ModelNotFoundException|HttpException $exception) {
                $results[] = ['error' => self::errorText($exception), ...($exception instanceof ValidationException ? ['errors' => $exception->errors()] : [])];
            }
        }

        return $results;
    }

    /** @param  ValidationException|ModelNotFoundException<Model>|HttpException  $exception */
    public static function errorText(ValidationException|ModelNotFoundException|HttpException $exception): string
    {
        if ($exception instanceof ValidationException) {
            return implode(' ', Arr::flatten($exception->errors()));
        }

        return match ($exception instanceof HttpException ? $exception->getStatusCode() : 404) {
            402 => (string) __('sequences::subscribe.required'),
            403 => (string) __('sequences::work.denied'),
            404 => (string) __('sequences::enroll.unavailable'),
            409 => (string) __('sequences::work.stale'),
            default => throw $exception,
        };
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function checked(mixed $row, array $rules): array
    {
        if (! is_array($row)) {
            throw ValidationException::withMessages(['record' => __('validation.array', ['attribute' => 'record'])]);
        }
        $fields = array_keys($rules);
        self::refuseUnknown($row, $fields);

        return Validator::make($row, $rules, attributes: array_combine($fields, $fields))->validate();
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @param  list<string>  $accepted
     */
    public static function refuseUnknown(array $row, array $accepted, string $path = ''): void
    {
        $unknown = array_diff(array_map(strval(...), array_keys($row)), $accepted);
        throw_if($unknown !== [], ValidationException::withMessages(Arr::mapWithKeys($unknown, static fn (string $key): array => [
            $path.mb_scrub($key) => __('sequences::work.unknown_key', ['name' => $path.mb_scrub($key), 'accepted' => implode(', ', $accepted)]),
        ])));
    }

    /** @param  array<string, mixed>  $row */
    public static function at(array $row): ?CarbonImmutable
    {
        return is_string($row['at'] ?? null) ? CarbonImmutable::instance(Date::parse($row['at']))->utc() : null;
    }

    /** @param  array<string, mixed>  $row */
    public static function draft(User $user, ?Sequence $sequence, array $row): Definition
    {
        $defaults = $sequence instanceof Sequence ? $sequence->draft : new Definition(timezone: $user->effectiveTimezone());
        $row += $defaults->toArray();
        $steps = is_array($row['steps']) ? $row['steps'] : [];
        $saved = array_column($defaults->toArray()['steps'], null, 'id');

        foreach ($steps as $index => $step) {
            if (! is_array($step)) {
                continue;
            }

            $kept = is_string($step['id'] ?? null) ? ($saved[$step['id']] ?? []) : [];
            // A path names a stored file, so only the app adds one. A caller may send back what it read.
            throw_if(! in_array($step['attachments'] ?? [], [[], $kept['attachments'] ?? []], true), ValidationException::withMessages([
                "steps.$index.attachments" => __('sequences::editor.files_in_app'),
            ]));
            $steps[$index] = [
                ...$step,
                'id' => $step['id'] ?? (string) Str::ulid(),
                ...(($kept['kind'] ?? null) === ($step['kind'] ?? null) ? array_diff_key($kept, $step) : []),
            ];
        }

        return Definition::checked([...$row, 'steps' => $steps], $user->currentWorkspace, author: $user);
    }

    /** @param  array<string, mixed>  $row */
    public static function enrollment(array $row): EnrollmentInput
    {
        $previewAt = $row['preview_at'] ?? null;

        return EnrollmentInput::checked(CrmEntity::from((string) $row['source_type']), (string) $row['source_id'], [
            'target' => $row['target'] ?? null, 'ownerId' => $row['owner_id'] ?? null, 'recipientId' => $row['recipient_id'] ?? null,
            // REST turns an empty string into null, so either one is the choice to have no address.
            'address' => array_key_exists('address', $row) ? (string) $row['address'] : null, 'overrides' => $row['overrides'] ?? [],
            'mailboxId' => $row['mailbox_id'] ?? null, 'startsOn' => $row['starts_on'] ?? null,
        ], is_numeric($previewAt) ? (int) $previewAt : now()->getTimestamp(),
            is_string($row['approval'] ?? null) ? $row['approval'] : null,
            is_string($row['restart_after'] ?? null) ? $row['restart_after'] : null);
    }
}
