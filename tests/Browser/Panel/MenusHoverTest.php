<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

const NOTE_ROW = '[data-slot="records"] tbody tr';

const SHOW_LINKED_RECORDS = NOTE_ROW.' button[aria-label="Show all 3 linked records"]';

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
});

function noteLinkedToThreePeople(User $user): void
{
    $owners = [$user, $user->currentWorkspace];
    $note = Note::factory()->recycle($owners)->create();
    $note->people()->attach(People::factory()->count(3)->recycle($owners)->create());
}

it('keeps a board card looking hovered while its menu is open', function (string $model, string $attribute, string $path, array $extras): void {
    $record = boardRecord($this->user, $model, $attribute, boardStageOptionIds($model, $attribute)[0]);
    $card = "[data-card=\"{$record->getKey()}\"]";
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/{$path}", 1440, 900)->assertVisible($card);

    expectHoverHeldWhileOpen($page, $card, "{$card} button[aria-label^=\"Actions for\"]", array_map(fn (string $extra): string => "{$card} {$extra}", $extras));
    $page->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, 'tasks/board', []],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'opportunities/board', ['[data-preview-trigger]']],
]);

it('keeps a sidebar chat looking hovered while its menu is open', function (bool $dark): void {
    DB::table('agent_conversations')->insert([
        'id' => 'cb1',
        'participant_type' => 'user',
        'participant_id' => $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'title' => 'Acme onboarding',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900)->assertSee('Acme onboarding');
    $chat = '#sidebar li:has(button[aria-label="Chat actions"]) a';

    expectHoverHeldWhileOpen($page, $chat, '#sidebar button[aria-label="Chat actions"]', ["{$chat} > span:first-child", "{$chat} > span[title]"], $dark);
    $page->assertNoJavaScriptErrors();
})->with(['light' => false, 'dark' => true]);

it('keeps a list row looking hovered while its relations menu is open', function (bool $dark): void {
    noteLinkedToThreePeople($this->user);
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/notes/list", 1440, 900);

    expectHoverHeldWhileOpen($page, NOTE_ROW, SHOW_LINKED_RECORDS, [], $dark);
    $page->assertNoJavaScriptErrors();
})->with(['light' => false, 'dark' => true]);

it('keeps a composer picker button looking hovered while its menu is open', function (bool $dark): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $this->user->id,
        'workspace_id' => $this->workspace->id,
        'email_address' => 'olivia@acme.example',
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/email", 1440, 900)->click(byRole('button', 'Compose').' >> nth=0');
    $picker = 'button[aria-label="Signature"]';

    expectHoverHeldWhileOpen($page->assertVisible($picker), $picker, $picker, [], $dark);
    $page->assertNoJavaScriptErrors();
})->with(['light' => false, 'dark' => true]);

it('keeps pinned cells in step with a row whose popover is open', function (): void {
    noteLinkedToThreePeople($this->user);
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/notes/list", 1440, 900)
        ->click('thead [data-column-menu-trigger] >> nth=0')
        ->click(byRole('menuitem', 'Pin to left'))
        ->assertVisible('td[data-pinned-last]');

    expectHoverHeldWhileOpen($page, NOTE_ROW, SHOW_LINKED_RECORDS, [NOTE_ROW.' td[data-pinned-last]', NOTE_ROW.' td:has([role="checkbox"])']);
    $page->assertNoJavaScriptErrors();
});

it('leaves a collapse toggle that rests expanded looking the same as when it is collapsed', function (bool $dark): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $page = openCompanyRecord($this->user, $company);

    if ($dark) {
        $page->script('document.documentElement.classList.add("dark")');
    }

    expect($page->wait(0.4)->script(<<<'JS'
        (() => {
            const toggles = [...document.querySelectorAll('[aria-expanded="true"]')].filter((element) => element.checkVisibility() && !element.matches('[aria-haspopup]'));
            const look = (element) => [getComputedStyle(element).backgroundColor, getComputedStyle(element).color].join(' | ');

            const drifted = toggles.filter((element) => {
                element.style.transition = 'none';
                const expanded = look(element);
                element.setAttribute('aria-expanded', 'false');
                const collapsed = look(element);
                element.setAttribute('aria-expanded', 'true');
                element.style.transition = '';

                return expanded !== collapsed;
            }).map((element) => element.outerHTML);

            return { toggles: toggles.length > 1, drifted };
        })()
        JS))->toBe(['toggles' => true, 'drifted' => []]);
    $page->assertNoJavaScriptErrors();
})->with(['light' => false, 'dark' => true]);
