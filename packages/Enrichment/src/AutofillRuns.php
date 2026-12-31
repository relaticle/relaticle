<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Filament\Integration\Support\SourceMark;
use Relaticle\Enrichment\Actions\RunAutofill;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Queries\AutofillQuery;

/**
 * @phpstan-type Notice array{status: 'success'|'warning', title: string, body?: string}
 * @phpstan-type Cost array{body: string, credits: string|null}
 */
final readonly class AutofillRuns
{
    public function __construct(private AutofillQuery $query, private AttributesAutofill $autofill, private RunAutofill $run) {}

    /** @return Collection<int, CustomAttribute> */
    public function attributes(?Workspace $workspace, string $entityType): Collection
    {
        return $workspace instanceof Workspace && AttributesAutofill::allowed($workspace->getKey())
            ? $this->query->attributes($workspace->getKey(), $entityType)
            : new Collection;
    }

    /** @return Collection<int, CustomAttribute> */
    public function runnable(Workspace $workspace, string $entityType): Collection
    {
        return $this->attributes($workspace, $entityType)
            ->filter(static fn (CustomAttribute $attribute): bool => AttributesAutofill::runnable($workspace, $attribute))
            ->values();
    }

    /**
     * @param  list<CustomAttribute>  $attributes
     * @param  list<string>  $recordIds
     * @return array{records: list<string>, notices: list<Notice>}
     */
    public function start(User $user, array $attributes, array $recordIds): array
    {
        // A Web agent attribute without the web or credits stops only itself so cheaper attributes still run.
        [$queued, $open, $short, $web, $records] = [0, 0, false, false, []];
        foreach ($attributes as $attribute) {
            $result = $this->run->execute($user, $attribute, $recordIds);
            [$queued, $open, $records] = [$queued + $result['queued'], $open + $result['open'], [...$records, ...$result['records']]];
            $web = $web || $result['error'] === 'web';
            $short = $short || $result['error'] === 'credits';
        }

        return [
            'records' => array_values(array_unique($records)),
            'notices' => array_values(array_filter([
                $web ? $this->webUnavailable() : null,
                match (true) {
                    $short && $queued > 0 => ['status' => 'warning', 'title' => __('enrichment::enrichment.autofill.partial', ['queued' => $queued, 'count' => $open])],
                    $short => ['status' => 'warning', 'title' => __('enrichment::enrichment.autofill.credits')],
                    $queued === 0 && $web => null,
                    $queued === 0 => ['status' => 'warning', 'title' => __('enrichment::enrichment.autofill.nothing')],
                    default => [
                        'status' => 'success',
                        'title' => __('enrichment::enrichment.autofill.requested'),
                        'body' => trans_choice('enrichment::enrichment.autofill.recalculating', $queued, ['count' => $queued]),
                    ],
                },
            ])),
        ];
    }

    /** @return Notice */
    public function webUnavailable(): array
    {
        return ['status' => 'warning', 'title' => __('enrichment::enrichment.autofill.web_unavailable')];
    }

    /** @return Cost */
    public function columnCost(User $user, Workspace $workspace, CustomAttribute $attribute): array
    {
        return $this->recordsCost($user, $workspace, $attribute, $this->query->fillableRecordIds($attribute));
    }

    /**
     * @param  list<string>  $recordIds
     * @return Cost
     */
    public function recordsCost(User $user, Workspace $workspace, CustomAttribute $attribute, array $recordIds): array
    {
        $count = count($this->query->openRecords($user, $attribute, $recordIds));

        return $this->cost('records', $count, $this->autofill->quote($workspace, $attribute, $count));
    }

    /** @return Cost */
    public function recordCost(Workspace $workspace, People|Company $record): array
    {
        $runnable = $this->runnable($workspace, $record->getMorphClass());
        if ($runnable->isEmpty()) {
            return ['body' => (string) __('enrichment::enrichment.autofill.web_unavailable'), 'credits' => null];
        }

        $record->loadMissing('customAttributeValues.customAttribute');
        $rows = $this->query->rows($record)->keyBy('custom_attribute_id');
        $open = $runnable->filter(function (CustomAttribute $attribute) use ($rows, $record): bool {
            $row = $rows->get($attribute->getKey());

            return $row?->status->inFlight() !== true && $this->autofill->open($row, $record, $attribute);
        });

        return $this->cost('values', $open->count(), $open->sum(fn (CustomAttribute $attribute): int => $this->autofill->price($workspace, $attribute)));
    }

    /** @return list<array{name: string, filled: bool, level: string|null, reasoning: string|null, sources: list<string>}> */
    public function items(Workspace $workspace, People|Company $record): array
    {
        return array_values($this->attributes($workspace, $record->getMorphClass())->map(static function (CustomAttribute $attribute) use ($record): array {
            $value = SourceMark::value($record, $attribute);
            $filled = $value?->source === WriteSource::Ai;
            $rated = $filled && $value->confidence !== null && AutofillSetting::of($attribute)->showsConfidence();

            return [
                'name' => $attribute->name,
                'filled' => $filled,
                'level' => $rated ? SourceMark::level($value->confidence) : null,
                'reasoning' => $rated ? $value->reasoning : null,
                'sources' => $filled ? array_values(array_filter(
                    $value->citations ?? [],
                    static fn (string $url): bool => preg_match('#^https?://#i', $url) === 1,
                )) : [],
            ];
        })->all());
    }

    /** @return Cost */
    private function cost(string $unit, int $count, int $credits): array
    {
        return [
            'body' => $count === 0 ? __('enrichment::enrichment.autofill.nothing') : trans_choice("enrichment::enrichment.autofill.{$unit}", $count, ['count' => $count]),
            'credits' => $count === 0 || $credits === 0 ? null : trans_choice('enrichment::enrichment.autofill.credits_used', $credits, ['count' => $credits]),
        ];
    }
}
