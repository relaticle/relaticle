<?php

declare(strict_types=1);

namespace App\Web\Notes\Support;

use App\Data\TableStateData;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Enums\FilterCondition;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The notes the address of the cards asks for, in the words every list of records understands.
 */
final readonly class RequestedNotes
{
    public const array PAGE_SIZES = [24, 48, 96];

    private const string PER_PAGE = 'notes.cards.per_page';

    private const int MOST_WORDS = 10;

    public function __construct(private RecordTable $table) {}

    public function state(Request $request, User $user, Workspace $workspace): TableStateData
    {
        $state = $this->table->normalized(CrmEntity::Note, $user, $workspace, new TableStateData(filters: [
            ...$request->collect('filters')->all(),
            'conditions' => ['rules' => array_map(
                static fn (string $word): array => ['field' => 'title', 'condition' => FilterCondition::Contains->value, 'value' => $word],
                array_slice(array_values(array_filter(explode(' ', Str::squish($this->search($request))), filled(...))), 0, self::MOST_WORDS),
            )],
        ]));
        $state->perPage = $this->perPage($request);

        return $state;
    }

    public function search(Request $request): string
    {
        return $request->string('search')->toString();
    }

    /** The size a member picked stays until they sign out. */
    private function perPage(Request $request): int
    {
        if (in_array($request->integer('perPage'), self::PAGE_SIZES, true)) {
            $request->session()->put(self::PER_PAGE, $request->integer('perPage'));
        }

        return (int) $request->session()->get(self::PER_PAGE, self::PAGE_SIZES[0]);
    }
}
