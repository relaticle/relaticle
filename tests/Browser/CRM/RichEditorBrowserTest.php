<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Note;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CustomAttributes\RichEditorFieldType;
use App\Support\RichEditor\ChecklistPlugin;
use App\Support\RichEditor\TaskItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pest\Browser\Api\AwaitableWebpage;

mutates(RichEditorFieldType::class, ChecklistPlugin::class, TaskItem::class);

pest()->group('webkit');

const WRITING = '[role=dialog] [data-rich-text] [role=textbox]';

const SLASH_MENU = '[role=dialog] [role=listbox][aria-label="Blocks"]';

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
});

function writeNewNote(User $user, string $text, int $width = 1440, int $height = 900): AwaitableWebpage
{
    return visitAs($user, "/app/{$user->currentWorkspace->slug}/notes", $width, $height)
        ->click(byRole('button', 'New note'))
        ->typeSlowly(WRITING, $text, 10);
}

function textTools(string $inner = ''): string
{
    return byRole('toolbar', 'Text style').($inner === '' ? '' : " >> {$inner}");
}

function writtenHtml(): string
{
    return sprintf("document.querySelector('%s').innerHTML", WRITING);
}

function storedHtml(Workspace $workspace, Note|Task $record, string $code): string
{
    $attribute = CustomAttribute::query()->withoutGlobalScopes()
        ->where('tenant_id', $workspace->getKey())
        ->where('entity_type', $record->getMorphClass())
        ->where('code', $code)
        ->sole();

    return (string) DB::table('custom_attribute_values')
        ->where('entity_id', $record->getKey())
        ->where('custom_attribute_id', $attribute->getKey())
        ->value('text_value');
}

it('hides the text tools when the caret has no text selection', function (): void {
    writeNewNote($this->user, '# Quarterly review')
        ->assertScript(writtenHtml(), '<h1>Quarterly review</h1>')
        ->assertMissing(textTools())
        ->keys(WRITING, 'Shift+ArrowLeft')
        ->assertVisible(textTools())
        ->keys(WRITING, 'ArrowRight')
        ->assertMissing(textTools())
        ->assertNoJavaScriptErrors();
});

it('turns selected text into a heading, another level and body text, and saves the last choice', function (): void {
    $style = textTools(byRole('combobox', 'Text style'));

    writeNewNote($this->user, 'Quarterly review')
        ->type(inRole('dialog', 'Create Note', 'internal:role=textbox >> nth=0'), 'Quarterly plan')
        ->keys(WRITING, array_fill(0, 6, 'Shift+ArrowLeft'))
        ->assertValue($style, 'paragraph')
        ->select($style, 'Heading 1')
        ->assertScript(writtenHtml(), '<h1>Quarterly review</h1>')
        ->assertValue($style, 'h1')
        ->select($style, 'Heading 2')
        ->assertScript(writtenHtml(), '<h2>Quarterly review</h2>')
        ->select($style, 'Body')
        ->assertScript(writtenHtml(), '<p>Quarterly review</p>')
        ->select($style, 'Heading 1')
        ->assertScript(writtenHtml(), '<h1>Quarterly review</h1>')
        ->click(byRole('button', 'Create'))
        ->assertSee('Created')
        ->assertNoJavaScriptErrors();

    expect(storedHtml($this->workspace, Note::query()->withoutGlobalScopes()->where('title', 'Quarterly plan')->sole(), 'body'))->toContain('<h1>Quarterly review</h1>');
});

it('fits the text tools inside a phone screen in both themes', function (): void {
    $fits = "(() => { const box = document.querySelector('[role=toolbar]').getBoundingClientRect(); return box.left >= 0 && box.right <= innerWidth && box.top >= 0 && document.documentElement.scrollWidth <= innerWidth; })()";

    $page = writeNewNote($this->user, "Introduction\nQuarterly review", 390, 844)
        ->keys(WRITING, array_fill(0, 16, 'Shift+ArrowLeft'))
        ->assertVisible(textTools())
        ->assertScript($fits, true);

    $page->script('document.documentElement.classList.add("dark")');

    $page->assertVisible(textTools())
        ->assertScript($fits, true)
        ->select(textTools(byRole('combobox', 'Text style')), 'Heading 1')
        ->assertScript(writtenHtml(), '<p>Introduction</p><h1>Quarterly review</h1>')
        ->assertNoJavaScriptErrors();
});

it('spaces paragraphs apart and shows the slash hint only while there is nothing written', function (): void {
    $hint = '[role=dialog] [data-rich-text] >> internal:text=/Type .* to insert a heading/';

    writeNewNote($this->user, '')
        ->assertVisible($hint)
        ->typeSlowly(WRITING, "Agenda\nNext steps", 10)
        ->assertMissing($hint)
        ->assertScript(sprintf("(() => { const [first, second] = document.querySelectorAll('%s > p'); return second.getBoundingClientRect().top > first.getBoundingClientRect().bottom; })()", WRITING), true)
        ->assertNoJavaScriptErrors();
});

it('lets a slash menu item be chosen above the form it is written in', function (int $width, int $height): void {
    writeNewNote($this->user, '/', $width, $height)
        ->assertVisible(SLASH_MENU)
        ->assertScript(sprintf("(() => { const menu = document.querySelector('%s'); const box = menu.getBoundingClientRect(); return menu.contains(document.elementFromPoint(box.left + box.width / 2, box.top + 20)) && box.top >= 0 && box.bottom <= innerHeight && box.right <= innerWidth; })()", SLASH_MENU), true)
        ->click(SLASH_MENU.' >> internal:role=option[name="Heading 1"i]')
        ->assertMissing(SLASH_MENU)
        ->assertCount(WRITING.' h1', 1)
        ->assertNoJavaScriptErrors();
})->with([
    'phone' => [390, 844],
    'desktop' => [1440, 900],
]);

it('builds, ticks and saves a checklist in a task description', function (): void {
    $list = WRITING.' ul[data-type=\"taskList\"]';
    $form = fn (string $name): string => byRole('dialog', $name);

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/tasks", 1440, 900)
        ->click(byRole('button', 'New task'))
        ->type($form('Create Task').' >> internal:role=textbox >> nth=0', 'Prepare the offsite')
        ->typeSlowly(WRITING, '/checklist', 10)
        ->assertVisible(SLASH_MENU)
        ->keys(WRITING, 'Enter')
        ->typeSlowly(WRITING, 'Call ', 10)
        ->keys(WRITING, 'ControlOrMeta+b')
        ->typeSlowly(WRITING, 'Bob', 10)
        ->keys(WRITING, ['ControlOrMeta+b', 'Enter'])
        ->typeSlowly(WRITING, 'Send quote', 10)
        ->keys(WRITING, ['Enter', 'Enter'])
        ->typeSlowly(WRITING, '[ ] Book room', 10)
        ->assertScript("document.querySelectorAll(\"{$list} > li\").length", 3)
        ->assertScript("getComputedStyle(document.querySelector(\"{$list}\")).listStyleType", 'none')
        ->assertScript("(() => { const item = document.querySelector(\"{$list} > li\"); const [box, text] = [item.querySelector('label'), item.querySelector('p')].map((part) => part.getBoundingClientRect()); return box.width >= 24 && box.height >= 24 && box.right <= text.left && Math.abs(box.top + box.height / 2 - text.top - text.height / 2) < 6; })()", true)
        ->click(byRole('checkbox', 'Checklist item: Call Bob'))
        ->assertCount(WRITING.' li[data-checked="true"]', 1)
        ->assertScript("(() => { const bold = document.querySelector('".WRITING." li[data-checked=\"true\"] strong'); return getComputedStyle(bold).color === getComputedStyle(bold.closest('p')).color; })()", true)
        ->click(byRole('button', 'Create'))
        ->assertSee('Created')
        ->assertMissing($form('Create Task'))
        ->assertNoJavaScriptErrors();

    $description = storedHtml($this->workspace, Task::query()->withoutGlobalScopes()->where('title', 'Prepare the offsite')->sole(), TaskField::DESCRIPTION->value);

    expect(substr_count($description, 'data-checked="true"'))->toBe(1)
        ->and(substr_count($description, 'data-checked="false"'))->toBe(2);

    $page->click(companyListRow('Prepare the offsite', 'internal:text="Prepare the offsite"s'))
        ->assertChecked(byRole('checkbox', 'Checklist item: Call Bob'))
        ->assertNotChecked(byRole('checkbox', 'Checklist item: Send quote'))
        ->assertNoJavaScriptErrors();
});

it('keeps the slash hint off a saved plain-text description', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Send proposal to Tim']);
    CustomAttributeValue::query()->create([
        'id' => (string) Str::ulid(),
        'entity_type' => 'task',
        'entity_id' => $task->id,
        'custom_attribute_id' => DB::table('custom_attributes')->where('tenant_id', $this->workspace->id)->where('entity_type', 'task')->where('code', TaskField::DESCRIPTION->value)->value('id'),
        'tenant_id' => $this->workspace->id,
        'text_value' => 'Prepare and send the final proposal to Tim',
    ]);

    visitAs($this->user, "/app/{$this->workspace->slug}/tasks?task={$task->getKey()}", 1440, 900)
        ->assertSeeIn(WRITING, 'Prepare and send the final proposal to Tim')
        ->assertDontSeeIn('[role=dialog] [data-rich-text]', 'to insert a heading')
        ->assertNoJavaScriptErrors();
});
