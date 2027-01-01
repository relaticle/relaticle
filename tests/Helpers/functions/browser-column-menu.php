<?php

declare(strict_types=1);

use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Models\TablePreference;
use App\Models\User;
use App\Models\Workspace;
use Pest\Browser\Api\AwaitableWebpage;

function companiesTable(User $user, string $slug): AwaitableWebpage
{
    return visitAs($user, "/app/{$slug}/companies", 1440, 900)
        ->assertPresent('th[data-column] [data-column-menu-trigger]');
}

function hideListColumns(User $user, Workspace $workspace, CrmEntity $entity, string ...$columns): void
{
    TablePreference::factory()->for($user)->for($workspace)->create([
        'entity' => $entity,
        'state' => new TableStateData(columns: array_map(
            fn (string $name): array => ['type' => 'column', 'name' => $name, 'isToggled' => false],
            $columns,
        )),
    ]);
}

function columnHeader(string $column): string
{
    return "th[data-column=\"{$column}\"]";
}

function columnTrigger(string $column): string
{
    return columnHeader($column).' [data-column-menu-trigger]';
}

function savedTable(User $user): ?TableStateData
{
    return TablePreference::query()->withoutGlobalScopes()->whereBelongsTo($user)->first()?->state;
}

function headerOrder(): string
{
    return '[...document.querySelectorAll("th[data-column]")].map((th) => th.dataset.column)';
}

function openColumnMenu(string $column): string
{
    return sprintf('document.querySelector(`%s`).click()', columnTrigger($column));
}

function openMenuOf(AwaitableWebpage $page, string $column): AwaitableWebpage
{
    return waitUntil($page->click(columnTrigger($column)), menuItemFocused());
}

function closeColumnMenu(AwaitableWebpage $page): AwaitableWebpage
{
    return waitUntil($page->keys(':focus', 'Escape'), visibleMenuItems().'.length === 0');
}

function columnMenuItem(string $key): string
{
    [$role, $name] = match ($key) {
        'sortAscending' => ['menuitemradio', 'Sort ascending'],
        'sortDescending' => ['menuitemradio', 'Sort descending'],
        'moveLeft' => ['menuitem', 'Move left'],
        'moveRight' => ['menuitem', 'Move right'],
        'autofillSettings' => ['menuitem', 'AI autofill settings'],
        'autofillColumn' => ['menuitem', 'Run AI autofill'],
        'pin' => ['menuitem', 'Pin to left'],
        'unpin' => ['menuitem', 'Unpin'],
        'editLabel' => ['menuitem', 'Edit column label'],
        'hide' => ['menuitem', 'Hide from view'],
        'editAttribute' => ['menuitem', 'Edit attribute'],
    };

    return inRole('menu', 'Column options', byRole($role, $name));
}

function visibleMenuItems(): string
{
    return '[...document.querySelectorAll(`[role=menu][aria-label="Column options"] [role^=menuitem]`)].filter((item) => item.checkVisibility()).map((item) => item.textContent.trim())';
}

function menuItemFocused(): string
{
    return 'document.activeElement.closest("[role=menu]")?.checkVisibility() === true';
}

function waitUntil(AwaitableWebpage $page, string $expression): AwaitableWebpage
{
    foreach (range(1, 50) as $attempt) {
        if ($page->script($expression) === true) {
            return $page;
        }

        $page->wait(0.1);
    }

    return $page->assertScript($expression, true);
}

function focusedColumn(): string
{
    return 'document.activeElement.closest("th[data-column]")?.dataset.column ?? null';
}

function pressHeader(string $column, string $on, int $moveBy, string $pointerType = 'mouse'): string
{
    return sprintf(<<<'JS'
        (() => {
            const target = document.querySelector(`%s %s`);
            const box = target.getBoundingClientRect();
            const x = box.left + box.width / 2;
            const y = box.top + box.height / 2;
            const pointer = (type, clientX, on = document) => on.dispatchEvent(new PointerEvent(type, { bubbles: true, button: 0, pointerId: 1, pointerType: %s, clientX, clientY: y }));
            pointer('pointerdown', x, target);
            pointer('pointermove', x + %d);
            const dragging = !!document.querySelector('th[data-dragged]');
            pointer('pointermove', x);
            pointer('pointerup', x);
            target.click();
            return dragging;
        })();
    JS, columnHeader($column), $on, json_encode($pointerType), $moveBy);
}

function openViewSettings(AwaitableWebpage $page): AwaitableWebpage
{
    if ($page->script('innerWidth < 640') === true) {
        openPhoneTool($page, 'fields');
    } else {
        $page->click(byRole('button', 'View settings'));
    }

    return $page->assertVisible(byRole('group', 'View settings'));
}

function openPhoneTool(mixed $page, string $tool): mixed
{
    $name = match ($tool) {
        'filter' => 'Filter',
        'sort' => 'Sort',
        'group' => 'Group',
        'fields' => '(Fields in rows|View settings)',
        'select' => 'Select',
        'transfer' => 'Import \/ Export',
    };

    return $page->click(byRole('button', 'View and filter'))
        ->wait(0.3)
        ->click(inRole('dialog', 'View and filter', "internal:role=button[name=/^{$name}( |$)/]"))
        ->wait(0.3);
}

function settingsRow(string $column, string $control = ''): string
{
    return trim(sprintf('[role=group][aria-label="View settings"] :is([data-drag-key="%1$s"], [data-column-pinned="%1$s"]) %2$s', $column, $control));
}

function settingsMenuItem(string $key): string
{
    return 'internal:role=menu[name=/^Options for /] >> '.byRole('menuitem', match ($key) {
        'label' => 'Edit column label',
        'remove' => 'Hide from view',
    });
}

function removeFromSettings(AwaitableWebpage $page, string $column): AwaitableWebpage
{
    return $page->click(settingsRow($column, '[data-row-menu]'))
        ->click(settingsMenuItem('remove'));
}

function settingsOrder(): string
{
    return '[...document.querySelectorAll(`[role=group][aria-label="View settings"] :is([data-drag-key], [data-column-pinned])`)].map((row) => row.dataset.dragKey ?? row.dataset.columnPinned)';
}
