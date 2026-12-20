<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
final class Definition extends Data
{
    /**
     * @param  list<Step>  $steps
     * @param  list<int>  $days
     */
    public function __construct(
        #[DataCollectionOf(Step::class)]
        public readonly array $steps = [],
        public readonly array $days = [1, 2, 3, 4, 5],
        public readonly string $startsAt = '09:00',
        public readonly string $endsAt = '17:00',
        public readonly string $timezone = 'UTC',
    ) {}

    /** @param array<string, mixed> $input */
    public static function checked(array $input, Workspace $workspace, bool $publishing = false): self
    {
        $steps = is_array($input['steps'] ?? null) ? $input['steps'] : [];
        $assigned = array_filter(array_column($steps, 'assignee_id'), is_string(...));
        $members = $assigned === [] ? [] : User::query()->memberOf($workspace)->whereKey($assigned)->modelKeys();
        $last = count($steps) - 1;

        $validator = Validator::make($input, [
            'steps' => [$publishing ? 'required' : 'present', 'array', 'list'],
            'steps.*' => ['array:id,kind,title,gap,unit,mode,policy,assignee_id,notes'],
            'steps.*.id' => ['required', 'ulid', 'distinct:ignore_case'],
            'steps.*.kind' => ['required', Rule::in(array_keys(Step::ICONS))],
            'steps.*.title' => ['required', 'string', 'max:255'],
            'steps.*.notes' => ['string', 'max:10000'],
            'steps.*.gap' => ['sometimes', 'required', 'integer', 'between:0,365'],
            'steps.*.unit' => ['sometimes', 'required', Rule::in(Step::UNITS)],
            'steps.*.mode' => ['sometimes', 'required', 'in:reminder'],
            'steps.*.policy' => ['sometimes', 'required', Rule::in(Step::POLICIES)],
            'steps.*.assignee_id' => ['nullable', 'ulid', Rule::in($members)],
            'days' => ['required', 'array', 'list', 'max:7'],
            'days.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'timezone' => ['required', 'timezone'],
        ], [
            'steps.required' => __('sequences::editor.empty'),
            'steps.*.policy.not_in' => __('sequences::editor.last_expiry'),
            'steps.*.assignee_id.in' => __('sequences::editor.invalid_member'),
            'steps.*.title.required' => __('sequences::editor.invalid_title'),
            'steps.*.gap.*' => __('sequences::editor.invalid_gap'),
            'days.required' => __('sequences::editor.invalid_days'),
            'ends_at.after' => __('sequences::editor.invalid_hours'),
        ]);

        // The explicit rule must merge after wildcard expansion to keep the policy allowlist and list order.
        if ($last >= 0) {
            $validator->addRules(["steps.$last.policy" => ['not_in:expire']]);
        }
        $data = $validator->validate();

        foreach ($steps as $index => $step) {
            if (blank($step['assignee_id'] ?? null)) {
                $data['steps'][$index]['assignee_id'] = null;
            }
        }

        $data['days'] = array_map(intval(...), $data['days']);
        sort($data['days']);

        return self::from($data);
    }
}
