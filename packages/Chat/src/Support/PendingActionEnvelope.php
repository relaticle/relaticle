<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

use Illuminate\Support\Arr;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;

final readonly class PendingActionEnvelope
{
    public const string TYPE = 'pending_action';

    /** @var list<string> */
    public const array REPLAY_DROPPED_KEYS = ['data', 'display'];

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $beforeDisplay
     * @param  array<string, mixed>  $afterMeta
     * @return array<string, mixed>
     */
    public static function for(PendingAction $pending, string $action, array $data, array $beforeDisplay = [], array $afterMeta = []): array
    {
        $envelope = [
            'type' => self::TYPE,
            'pending_action_id' => $pending->id,
            'turn_id' => $pending->turn_id,
            'action' => $action,
            'entity_type' => $pending->entity_type->value,
            'operation' => $pending->operation->value,
            'data' => $data,
            ...$beforeDisplay,
            'display' => $pending->display_data,
            'summary' => self::summary($pending),
            'meta' => ['agent_should_stop' => $pending->isPending()],
            ...$afterMeta,
        ];

        return $pending->isPending() ? $envelope : [...$envelope, ...self::decision($pending)];
    }

    /**
     * @return array{records: list<array{label: ?string, fields?: list<string>}>}
     */
    private static function summary(PendingAction $pending): array
    {
        return ['records' => array_map(static function (array $item) use ($pending): array {
            $fields = self::fieldNames($item['data']);

            return [
                'label' => ProposalLabel::of($pending->entity_type, $item['data'], $item['display']),
                ...($fields === [] ? [] : ['fields' => $fields]),
            ];
        }, ProposalPayload::from($pending)->items())];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private static function fieldNames(array $data): array
    {
        $fields = [];

        foreach ($data as $key => $value) {
            if (str_starts_with((string) $key, '_')) {
                continue;
            }

            if ($key === 'custom_attributes' && is_array($value)) {
                $fields = [...$fields, ...array_map(strval(...), array_keys($value))];

                continue;
            }

            $fields[] = (string) $key;
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private static function decision(PendingAction $pending): array
    {
        $outcome = Arr::only($pending->result_data ?? [], ['id', 'ids', 'items']);
        $verdict = $pending->status === PendingActionStatus::Approved ? 'approved, so it was written' : 'rejected, so nothing was written';

        return [
            'status' => $pending->status->value,
            ...($outcome === [] ? [] : ['outcome' => $outcome]),
            'message' => "The user already decided this exact proposal earlier in this turn: it was {$verdict}. Nothing is pending. Report that outcome to the user and do not propose it again.",
        ];
    }
}
