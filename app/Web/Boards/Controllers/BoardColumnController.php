<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Data\BoardStateData;
use App\Domain\Boards\Actions\AddBoardColumn;
use App\Domain\Boards\Actions\ChangeBoardColumn;
use App\Domain\Boards\Actions\DeleteBoardColumn;
use App\Domain\Boards\Data\OpenedBoard;
use App\Enums\OptionColor;
use App\Models\CustomAttributeValue;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Boards\Support\BoardAddress;
use App\Web\Boards\Support\BoardColumnRefusal;
use App\Web\Boards\Support\RequestedBoard;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class BoardColumnController
{
    public function __construct(private RequestedBoard $boards, private BoardAddress $address) {}

    /** What deleting the column would do to its cards. */
    public function show(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[RouteParameter('column')] string $column, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $board = $this->boards->open($request, $records, $user, $workspace);
        abort_if($board->column($column)?->isNoValue() !== false, 404);
        $count = CustomAttributeValue::query()->holdingOptionOnLiveRecord($board->field, $column)->count();

        return response()->json(['question' => $count === 0 ? '' : trans_choice('filament/pages/boards.stage_menu.delete_body', $count, [
            'count' => Number::format($count),
            'records' => trans_choice("filament/pages/boards.stage_menu.records.{$board->entity->value}", $count),
            'attribute' => $board->noun(),
            'column' => $board->column(BoardStateData::NO_VALUE_COLUMN)?->name,
        ])]);
    }

    public function store(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, AddBoardColumn $add): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:255'], 'color' => ['nullable', Rule::enum(OptionColor::class)]]);

        $board = $this->boards->open($request, $records, $user, $workspace);
        $name = $request->string('name')->trim()->toString();

        return $this->changed($board, $workspace, $name, fn () => $add->execute($user, $board, $name, $request->enum('color', OptionColor::class)?->value));
    }

    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[RouteParameter('column')] string $column, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ChangeBoardColumn $change): RedirectResponse
    {
        $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'was' => ['sometimes', 'string'],
            'color' => ['sometimes', Rule::enum(OptionColor::class)],
            'celebrate' => ['sometimes', 'boolean'],
        ]);

        $board = $this->boards->open($request, $records, $user, $workspace);
        $name = $request->has('name') ? $request->string('name')->trim()->toString() : null;
        $changes = array_filter([
            'name' => $name,
            'was' => $request->has('was') ? $request->string('was')->toString() : null,
            'color' => $request->enum('color', OptionColor::class)?->value,
            'celebrate' => $request->has('celebrate') ? $request->boolean('celebrate') : null,
        ], static fn (mixed $value): bool => $value !== null);

        return $this->changed($board, $workspace, $name, fn () => $change->execute($user, $board, $board->column($column) ?? abort(404), $changes));
    }

    public function destroy(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[RouteParameter('column')] string $column, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, DeleteBoardColumn $delete): RedirectResponse
    {
        $board = $this->boards->open($request, $records, $user, $workspace);

        return $this->changed($board, $workspace, null, fn () => $delete->execute($user, $board, $board->column($column) ?? abort(404)));
    }

    /**
     * @param  Closure(): void  $change
     */
    private function changed(OpenedBoard $board, Workspace $workspace, ?string $name, Closure $change): RedirectResponse
    {
        try {
            $change();
        } catch (ValidationException $exception) {
            throw BoardColumnRefusal::of($exception, $board, $name);
        }

        return redirect()->to($this->address->of($board, $workspace));
    }
}
