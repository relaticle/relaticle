<?php

declare(strict_types=1);

use App\Data\BoardStateData;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\TablePreference;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Pest\Browser\Api\AwaitableWebpage;

const BOARD_COLUMN_IDS = '[...document.querySelectorAll("[data-board] [data-column]")].map((column) => column.dataset.column)';

const COLLAPSED_COLUMN_IDS = '[...document.querySelectorAll("[data-board] [data-column]")].filter((column) => column.querySelector("[data-column-handle]").getAttribute("aria-label").startsWith("Expand ")).map((column) => column.dataset.column)';

const BOARD_SETTINGS_ROWS = '[...document.querySelectorAll("[role=group][aria-label=\"Board view settings\"] [data-drag-key]")].map((row) => row.dataset.dragKey)';

/**
 * @return list<string>
 */
function boardStageOptionIds(string $model, string $fieldCode): array
{
    return CustomAttribute::query()->withoutGlobalScopes()->where('entity_type', (new $model)->getMorphClass())->where('code', $fieldCode)->firstOrFail()
        ->options()->withoutGlobalScopes()->orderBy('sort_order')->pluck('id')->map(strval(...))->all();
}

function boardStage(string $id): CustomAttributeOption
{
    return CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail($id);
}

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $values
 */
function boardRecord(User $user, string $model, string $fieldCode, ?string $stage, array $attributes = [], array $values = []): Task|Opportunity
{
    $workspace = $user->ownedWorkspaces()->first();

    return resolve(CurrentWorkspace::class)->within($workspace, function () use ($user, $workspace, $model, $fieldCode, $stage, $attributes, $values): Task|Opportunity {
        if ($model === Opportunity::class) {
            $attributes += ['company_id' => Company::query()->value('id') ?? Company::factory()->recycle([$user, $workspace])->create()->getKey()];
        }

        $record = $model::factory()->recycle([$user, $workspace])->create($attributes);

        foreach ([$fieldCode => $stage, ...$values] as $code => $value) {
            if ($value !== null) {
                $record->saveCustomAttributeValue(CustomAttribute::query()->forEntity($model)->where('code', $code)->firstOrFail(), $value);
            }
        }

        if ($record instanceof Task) {
            $record->assignees()->attach($user);
        }

        return $record;
    });
}

function boardColumnValue(Task|Opportunity $record, string $fieldCode): ?string
{
    return resolve(CurrentWorkspace::class)->within($record->workspace, function () use ($record, $fieldCode): ?string {
        $field = CustomAttribute::query()->forEntity($record::class)->where('code', $fieldCode)->firstOrFail();
        $value = $record->fresh()->customAttributeValues()->where('custom_attribute_id', $field->getKey())->value($field->getValueColumn());

        return $value === null ? null : (string) $value;
    });
}

function waitForColumnValue(AwaitableWebpage $page, Task|Opportunity $record, string $fieldCode, ?string $expected): void
{
    waitForPage($page, fn (): bool => boardColumnValue($record, $fieldCode) === $expected);

    expect(boardColumnValue($record, $fieldCode))->toBe($expected);
}

function storedBoardState(User $user, CrmEntity $entity): ?BoardStateData
{
    return TablePreference::query()->withoutGlobalScopes()->whereBelongsTo($user)->where('entity', $entity)->first()?->board_state;
}

/**
 * @return ?list<string>
 */
function storedStageOrder(User $user, CrmEntity $entity): ?array
{
    return storedBoardState($user, $entity)?->stageOrder;
}

function waitForPage(AwaitableWebpage $page, Closure $done): void
{
    for ($attempt = 0; $attempt < 50 && ! $done(); $attempt++) {
        $page->wait(0.1);
    }
}

/**
 * @param  list<string>  $expected
 */
function waitForStoredStageOrder(AwaitableWebpage $page, User $user, CrmEntity $entity, array $expected): void
{
    waitForPage($page, fn (): bool => storedStageOrder($user, $entity) === $expected);

    expect(storedStageOrder($user, $entity))->toBe($expected);
}

function openBoard(User $user, string $path, int $width = 1440, string $query = '', int $height = 900): AwaitableWebpage
{
    test()->withVite();
    Event::listen(RequestHandled::class, fn (RequestHandled $handled) => $handled->request->route()?->flushController());

    return visitAs($user, "/app/{$user->ownedWorkspaces()->first()->slug}/{$path}{$query}", $width, $height)
        ->assertVisible('[data-board] [data-column] >> nth=0');
}

function boardHeading(string $id): string
{
    return "[data-board] [data-column=\"{$id}\"] [data-column-handle]";
}

function boardCell(string $id, ?string $lane = null): string
{
    return "[data-board] [data-cell=\"{$id}\"]".($lane === null ? '' : "[data-lane=\"{$lane}\"]");
}

function boardCard(Task|Opportunity $record): string
{
    return "[data-board] [data-card=\"{$record->getKey()}\"]";
}

function dragOnBoard(AwaitableWebpage $page, string $from, string $to): void
{
    $page->page()->locator($from)->dragTo($page->page()->locator($to), ['steps' => 20]);
}

function stageMenu(string $stage, string $inner): string
{
    return inRole('dialog', $stage, $inner);
}

function openStageMenu(AwaitableWebpage $page, string $id): AwaitableWebpage
{
    return $page->click(boardHeading($id))->assertVisible(byRole('dialog', boardStage($id)->name));
}

function collapseStageFromMenu(AwaitableWebpage $page, string $id): AwaitableWebpage
{
    return openStageMenu($page, $id)->click(stageMenu(boardStage($id)->name, 'button:has-text("Collapse")'));
}

function boardSettings(string $inner): string
{
    return inRole('group', 'Board view settings', $inner);
}

function openBoardSettings(AwaitableWebpage $page, ?string $step = null): AwaitableWebpage
{
    $page->click('[data-view-settings]')->assertVisible(byRole('group', 'Board view settings'));

    return $step === null ? $page : $page->click(boardSettings("[data-board-setting=\"{$step}\"]"));
}

function closeBoardSettings(AwaitableWebpage $page): AwaitableWebpage
{
    return $page->click('[data-view-settings]')->assertMissing(byRole('group', 'Board view settings'));
}

function groupBoardIntoLanes(AwaitableWebpage $page, string $lanes): AwaitableWebpage
{
    openBoardSettings($page, 'lanes')
        ->click(boardSettings(byRole('menuitemradio', $lanes)))
        ->assertVisible('[data-board] [data-cell][data-lane] >> nth=0');

    return closeBoardSettings($page);
}

function pressLayout(AwaitableWebpage $page, string $option): AwaitableWebpage
{
    return $page->click(byRole('button', $option))->assertAttribute(byRole('button', $option), 'aria-pressed', 'true');
}
