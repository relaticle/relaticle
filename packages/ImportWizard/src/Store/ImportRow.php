<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Store;

use App\Support\LikePattern;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Relaticle\ImportWizard\Data\RelationshipMatch;
use Relaticle\ImportWizard\Enums\ReviewFilter;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Spatie\LaravelData\DataCollection;

/**
 * Eloquent model for import rows within SQLite storage.
 *
 * This model is designed to be used with ImportStore's dynamic connections.
 * Use ImportStore::query() to get a properly bound query builder.
 *
 * @property int $row_number
 * @property Collection<string, mixed> $raw_data
 * @property Collection<string, string>|null $validation
 * @property Collection<string, mixed>|null $corrections
 * @property Collection<string, bool>|null $skipped
 * @property RowMatchAction|null $match_action
 * @property string|null $matched_id
 * @property DataCollection<int, RelationshipMatch>|null $relationships
 * @property bool $processed
 *
 * @method static Builder<static> withErrors(string $column)
 * @method static Builder<static> withCorrections(string $column)
 * @method static Builder<static> withOpenErrors()
 * @method static Builder<static> linkedThrough(string $link)
 * @method static Builder<static> withSkipped(string $column)
 * @method static Builder<static> valid()
 * @method static Builder<static> toCreate()
 * @method static Builder<static> toUpdate()
 * @method static Builder<static> toSkip()
 * @method static Builder<static> uniqueValuesFor(string $column)
 * @method static Builder<static> searchValue(string $column, string $search)
 * @method static Builder<static> forFilter(ReviewFilter $filter, string $column)
 */
#[WithoutIncrementing]
#[WithoutTimestamps]
#[Fillable([
    'row_number',
    'raw_data',
    'validation',
    'corrections',
    'skipped',
    'match_action',
    'matched_id',
    'relationships',
    'processed',
])]
#[Table(name: 'import_rows', key: 'row_number')]
final class ImportRow extends Model
{
    /** @use HasFactory<Factory<ImportRow>> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'raw_data' => AsCollection::class,
            'validation' => AsCollection::class,
            'corrections' => AsCollection::class,
            'skipped' => AsCollection::class,
            'match_action' => RowMatchAction::class,
            'relationships' => DataCollection::class.':'.RelationshipMatch::class,
            'processed' => 'boolean',
        ];
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withErrors(Builder $query, string $column): void
    {
        $query->whereRaw('json_extract(validation, ?) IS NOT NULL', ['$.'.$column]);
    }

    /**
     * Rows with an error in a value that nobody skipped.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withOpenErrors(Builder $query): void
    {
        $query
            ->whereNotNull('validation')
            ->where('validation', '!=', '{}')
            ->whereRaw(
                "EXISTS (
                    SELECT 1
                    FROM json_each(import_rows.validation) AS je
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM json_each(COALESCE(import_rows.skipped, '{}')) AS se
                        WHERE se.key = je.key
                    )
                )"
            );
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function linkedThrough(Builder $query, string $link): void
    {
        $query->whereRaw("EXISTS (SELECT 1 FROM json_each(relationships) WHERE json_extract(value, '$.relationship') = ?)", [$link]);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withCorrections(Builder $query, string $column): void
    {
        $query->whereRaw('json_extract(corrections, ?) IS NOT NULL', ['$.'.$column]);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withSkipped(Builder $query, string $column): void
    {
        $query->whereRaw('json_extract(skipped, ?) IS NOT NULL', ['$.'.$column]);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function valid(Builder $query): void
    {
        $query->where(function (Builder $q): void {
            $q->whereNull('validation')->orWhere('validation', '=', '{}');
        });
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function toCreate(Builder $query): void
    {
        $query->where('match_action', RowMatchAction::Create->value);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function toUpdate(Builder $query): void
    {
        $query->where('match_action', RowMatchAction::Update->value);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function toSkip(Builder $query): void
    {
        $query->where('match_action', RowMatchAction::Skip->value);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function uniqueValuesFor(Builder $query, string $column): void
    {
        $jsonPath = '$.'.$column;

        $query->selectRaw(
            'json_extract(raw_data, ?) as raw_value,
             COUNT(*) as count,
             MAX(json_extract(validation, ?)) as validation_error,
             MAX(json_extract(corrections, ?)) as correction,
             MAX(CASE WHEN json_extract(skipped, ?) IS NOT NULL THEN 1 ELSE 0 END) as is_skipped',
            [$jsonPath, $jsonPath, $jsonPath, $jsonPath]
        )
            ->groupBy('raw_value')
            ->orderByRaw('CASE WHEN raw_value IS NULL OR raw_value = "" THEN 0 ELSE 1 END');
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function searchValue(Builder $query, string $column, string $search): void
    {
        $escaped = LikePattern::escape($search);
        $query->whereRaw('json_extract(raw_data, ?) LIKE ? ESCAPE ?', ['$.'.$column, "%{$escaped}%", '\\']);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function forFilter(Builder $query, ReviewFilter $filter, string $column): void
    {
        match ($filter) {
            ReviewFilter::All => null,
            ReviewFilter::NeedsReview => $query
                ->whereRaw('json_extract(validation, ?) IS NOT NULL', ['$.'.$column])
                ->whereRaw('json_extract(skipped, ?) IS NULL', ['$.'.$column]),
            ReviewFilter::Modified => $query
                ->whereRaw('json_extract(corrections, ?) IS NOT NULL', ['$.'.$column])
                ->whereRaw('json_extract(skipped, ?) IS NULL', ['$.'.$column]),
            ReviewFilter::Skipped => $query->whereRaw('json_extract(skipped, ?) IS NOT NULL', ['$.'.$column]),
        };
    }

    /**
     * @param  Builder<static>  $query
     * @return array<string, int>
     */
    public static function countUniqueValuesByFilter(Builder $query, string $column): array
    {
        $jsonPath = '$.'.$column;

        $result = $query
            ->selectRaw('
                COUNT(DISTINCT json_extract(raw_data, ?)) as all_count,
                COUNT(DISTINCT CASE
                    WHEN json_extract(validation, ?) IS NOT NULL
                     AND json_extract(skipped, ?) IS NULL
                    THEN json_extract(raw_data, ?)
                END) as needs_review_count,
                COUNT(DISTINCT CASE
                    WHEN json_extract(corrections, ?) IS NOT NULL
                     AND json_extract(skipped, ?) IS NULL
                    THEN json_extract(raw_data, ?)
                END) as modified_count,
                COUNT(DISTINCT CASE
                    WHEN json_extract(skipped, ?) IS NOT NULL
                    THEN json_extract(raw_data, ?)
                END) as skipped_count
            ', [$jsonPath, $jsonPath, $jsonPath, $jsonPath, $jsonPath, $jsonPath, $jsonPath, $jsonPath, $jsonPath])
            ->first();

        return [
            ReviewFilter::All->value => (int) $result?->getAttribute('all_count'),
            ReviewFilter::NeedsReview->value => (int) $result?->getAttribute('needs_review_count'),
            ReviewFilter::Modified->value => (int) $result?->getAttribute('modified_count'),
            ReviewFilter::Skipped->value => (int) $result?->getAttribute('skipped_count'),
        ];
    }

    /**
     * @param  Builder<static>  $query
     * @param  array<string>  $columns
     * @return array<string, bool>
     */
    public static function getColumnErrorStatuses(Builder $query, array $columns): array
    {
        if ($columns === []) {
            return [];
        }

        $selectParts = [];
        $bindings = [];

        foreach ($columns as $column) {
            $selectParts[] = 'MAX(CASE WHEN json_extract(validation, ?) IS NOT NULL AND json_extract(skipped, ?) IS NULL THEN 1 ELSE 0 END) as '.$query->getGrammar()->wrap("has_error_{$column}");
            $bindings[] = '$.'.$column;
            $bindings[] = '$.'.$column;
        }

        /** @phpstan-ignore-next-line argument.type */
        $result = $query->selectRaw(implode(', ', $selectParts), $bindings)->first();

        $statuses = [];
        foreach ($columns as $column) {
            $statuses[$column] = (bool) ($result?->getAttribute("has_error_{$column}") ?? false);
        }

        return $statuses;
    }

    public function hasErrors(): bool
    {
        return $this->validation?->isNotEmpty() ?? false;
    }

    public function hasCorrections(): bool
    {
        return $this->corrections?->isNotEmpty() ?? false;
    }

    public function getFinalValue(string $column): mixed
    {
        if ($this->isValueWithheld($column)) {
            return null;
        }

        if ($this->corrections?->has($column)) {
            return $this->corrections->get($column);
        }

        return $this->raw_data->get($column);
    }

    /**
     * Whether the reviewer withheld this cell, either by skipping it or by
     * leaving it in error. getFinalValue() returns null for a withheld cell
     * exactly as it does for a genuinely empty one, so callers that need to
     * tell "no value carried" from "carried an empty value" must ask here.
     */
    public function isValueWithheld(string $column): bool
    {
        if ($this->isValueSkipped($column)) {
            return true;
        }

        return $this->hasValidationError($column);
    }

    public function isValueSkipped(string $column): bool
    {
        return $this->skipped?->has($column) ?? false;
    }

    public function hasValidationError(string $column): bool
    {
        return $this->validation?->has($column) ?? false;
    }

    public function validationError(string $column): ?string
    {
        $error = $this->validation?->get($column);

        return is_string($error) ? $error : null;
    }

    /** @return array<string, mixed> */
    public function getFinalData(): array
    {
        return $this->raw_data->merge($this->corrections ?? [])->all();
    }

    public function isCreate(): bool
    {
        return $this->match_action === RowMatchAction::Create;
    }

    public function isUpdate(): bool
    {
        return $this->match_action === RowMatchAction::Update;
    }

    public function isSkip(): bool
    {
        return $this->match_action === RowMatchAction::Skip;
    }
}
