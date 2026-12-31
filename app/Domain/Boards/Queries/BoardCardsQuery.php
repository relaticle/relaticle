<?php

declare(strict_types=1);

namespace App\Domain\Boards\Queries;

use App\Data\BoardStateData;
use App\Domain\Boards\Data\BoardColumn;
use App\Domain\Boards\Data\BoardLane;
use App\Domain\Boards\Data\BoardReach;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Enums\BoardGrouping;
use App\Domain\Records\Data\TableColumn;
use App\Domain\Records\Queries\RecordsQuery;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Support\RecordTable;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\JoinClause;

final readonly class BoardCardsQuery
{
    public const string POSITION = 'order_column';

    public function __construct(private RecordTable $table, private RecordTableQuery $records) {}

    /**
     * Every card of the board, filtered or not, with the column it stands in as `board_column`.
     *
     * @return Builder<Model>
     */
    public function all(OpenedBoard $board, Workspace $workspace): Builder
    {
        return $this->withColumn($board, $board->entity->model()::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where("{$board->entity->table()}.workspace_id", $workspace->getKey()));
    }

    /**
     * @return Builder<Model>
     */
    public function inColumn(OpenedBoard $board, Workspace $workspace, BoardColumn $column): Builder
    {
        return $this->all($board, $workspace)->where($this->value($board), $column->value());
    }

    /**
     * How many cards each column holds.
     *
     * @return array<string, int>
     */
    public function counts(OpenedBoard $board, User $user, Workspace $workspace): array
    {
        $value = $this->value($board);

        return $this->matching($board, $user, $workspace)->toBase()
            ->select("{$value} as board_column")
            ->selectRaw('count(*) as total')
            ->groupBy($value)
            ->get()
            ->mapWithKeys(static fn (object $row): array => [$row->board_column ?? BoardStateData::NO_VALUE_COLUMN => (int) $row->total])
            ->all();
    }

    /**
     * What the cards of each column are worth together.
     *
     * @return array<string, float>
     */
    public function sums(OpenedBoard $board, User $user, Workspace $workspace, CustomAttribute $amount): array
    {
        $value = $this->value($board);

        return $this->matching($board, $user, $workspace)->toBase()
            ->join('custom_attribute_values as board_amount', static function (JoinClause $join) use ($board, $amount): void {
                $join->on('board_amount.entity_id', '=', "{$board->entity->table()}.id")
                    ->where('board_amount.custom_attribute_id', $amount->getKey());
            })
            ->select("{$value} as board_column")
            ->selectRaw('sum(board_amount.float_value) as total')
            ->groupBy($value)
            ->get()
            ->mapWithKeys(static fn (object $row): array => [$row->board_column ?? BoardStateData::NO_VALUE_COLUMN => (float) $row->total])
            ->filter()
            ->all();
    }

    /**
     * The rows of the board with their first cards. A board without lanes is one row.
     *
     * @return array{lanes: list<BoardLane>, total: int}
     */
    public function lanes(OpenedBoard $board, User $user, Workspace $workspace, BoardReach $reach): array
    {
        $rows = $board->grouping instanceof BoardGrouping
            ? $this->laneRows($board, $board->grouping, $user, $workspace)
            : [['id' => null, 'of' => null, 'counts' => $this->counts($board, $user, $workspace)]];
        $columns = array_values(array_filter($board->shownColumns(), static fn (BoardColumn $column): bool => ! $column->isCollapsed || in_array($column->id, $reach->unfolded, true)));

        $lanes = array_map(fn (array $row): BoardLane => new BoardLane(
            id: $row['id'],
            of: $row['of'],
            counts: $row['counts'],
            cards: $this->cards($board, $user, $workspace, $row['id'], array_values(array_filter($columns, static fn (BoardColumn $column): bool => isset($row['counts'][$column->id]))), $reach),
        ), array_slice($rows, 0, $reach->lanes));

        new Collection(array_merge(...array_map(static fn (BoardLane $lane): array => array_merge(...array_values($lane->cards)), $lanes)))
            ->load(['creator', ...RecordsQuery::relations($board->entity)]);

        return ['lanes' => $lanes, 'total' => count($rows)];
    }

    /**
     * @return list<array{id: string, of: Company|User|null, counts: array<string, int>}>
     */
    private function laneRows(OpenedBoard $board, BoardGrouping $grouping, User $user, Workspace $workspace): array
    {
        $value = $this->value($board);
        $counts = [];

        $found = $grouping->join($this->matching($board, $user, $workspace))->toBase()
            ->select(["{$grouping->key()} as board_lane", "{$value} as board_column"])
            ->selectRaw('count(*) as total')
            ->groupBy($grouping->key(), $value)
            ->get();

        foreach ($found as $row) {
            $counts[$row->board_lane ?? BoardGrouping::EMPTY_LANE][$row->board_column ?? BoardStateData::NO_VALUE_COLUMN] = (int) $row->total;
        }

        $of = match ($grouping) {
            BoardGrouping::Company => Company::query()->withoutGlobalScope(WorkspaceScope::class)->whereBelongsTo($workspace)->with(['media', 'domainValue']),
            BoardGrouping::Assignee => User::query()->memberOf($workspace),
        };

        $rows = $of->whereKey(array_keys($counts))->orderBy('name')->get()
            ->map(static fn (Company|User $of): array => ['id' => (string) $of->getKey(), 'of' => $of, 'counts' => $counts[$of->getKey()]])
            ->all();

        if (isset($counts[BoardGrouping::EMPTY_LANE])) {
            $rows[] = ['id' => BoardGrouping::EMPTY_LANE, 'of' => null, 'counts' => $counts[BoardGrouping::EMPTY_LANE]];
        }

        return array_values($rows);
    }

    /**
     * @param  list<BoardColumn>  $columns
     * @return array<string, list<Model>>
     */
    private function cards(OpenedBoard $board, User $user, Workspace $workspace, ?string $lane, array $columns, BoardReach $reach): array
    {
        $table = $board->entity->table();
        $cards = array_fill_keys(array_column($columns, 'id'), []);
        $byLimit = [];

        foreach ($columns as $column) {
            $byLimit[$reach->cardsIn($lane, $column->id)][] = $column;
        }

        foreach ($byLimit as $limit => $limited) {
            $query = $this->matching($board, $user, $workspace, $limited, $board->sorts);

            if ($board->grouping instanceof BoardGrouping && $lane !== null) {
                $board->grouping->in($query, $lane);
            }

            $found = $query->orderBy("{$table}.".self::POSITION)->orderBy("{$table}.id")
                ->groupLimit($limit, $this->value($board))
                ->get();

            foreach ($found as $card) {
                $cards[$card->getAttribute('board_column') ?? BoardStateData::NO_VALUE_COLUMN][] = $card;
            }
        }

        return $cards;
    }

    /**
     * The cards of the shown columns that pass the filters.
     *
     * @param  ?list<BoardColumn>  $columns
     * @param  list<array{column: TableColumn, direction: 'asc'|'desc'}>  $sorts
     * @return Builder<Model>
     */
    private function matching(OpenedBoard $board, User $user, Workspace $workspace, ?array $columns = null, array $sorts = []): Builder
    {
        $columns ??= $board->shownColumns();
        $value = $this->value($board);

        return $this->withColumn($board, $this->records->matching($board->entity, $user, $workspace, $this->table->filtered($board->entity, $user, $workspace, $board->state->filters, $sorts)))
            ->where(static fn (Builder $query): Builder => $query
                ->whereIn($value, array_filter(array_map(static fn (BoardColumn $column): ?string => $column->value(), $columns)))
                ->when(array_any($columns, static fn (BoardColumn $column): bool => $column->isNoValue()), static fn (Builder $query): Builder => $query->orWhereNull($value)));
    }

    /**
     * @param  Builder<Model>  $cards
     * @return Builder<Model>
     */
    private function withColumn(OpenedBoard $board, Builder $cards): Builder
    {
        $table = $board->entity->table();

        return $cards
            ->leftJoin('custom_attribute_values as board_value', static function (JoinClause $join) use ($board, $table): void {
                $join->on('board_value.entity_id', '=', "{$table}.id")->where('board_value.custom_attribute_id', $board->field->getKey());
            })
            ->select(["{$table}.*", "{$this->value($board)} as board_column"]);
    }

    private function value(OpenedBoard $board): string
    {
        return "board_value.{$board->field->getValueColumn()}";
    }
}
