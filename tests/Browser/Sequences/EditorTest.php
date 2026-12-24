<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Tools\Sequences\SaveSequenceTool;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\SequenceVersion;
use Tests\Helpers\ChatBrowser;

pest()->group('webkit');

mutates(EditSequence::class, SequenceEditor::class);

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->path = "/app/{$this->user->currentWorkspace->slug}/sequences";
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Trial follow-up'], 0);
});

function holdSequenceRequest(AwaitableWebpage $page, string $method): void
{
    $page->script(<<<JS
        (() => {
            const original = window.fetch;
            window.fetch = (input, init) => {
                if (!String(init?.body).includes('$method')) return original(input, init);
                window.fetch = original;
                return new Promise((resolve, reject) => {
                    window.resumeRequest = () => resolve(original(input, init));
                    window.failRequest = () => reject(new TypeError('Offline'));
                });
            };
        })();
        JS);
}

describe('saved draft', function (): void {
    beforeEach(function (): void {
        $this->first = (string) Str::ulid();
        $this->second = (string) Str::ulid();
        $this->sequence = resolve(SaveSequence::class)->execute($this->user, $this->sequence, [
            'name' => $this->sequence->name,
            'steps' => [
                ['id' => $this->first, 'title' => 'Call', 'kind' => 'call'],
                ['id' => $this->second, 'title' => 'Confirm', 'kind' => 'task'],
            ],
        ], $this->sequence->revision);
        $this->url = $this->path.'/'.$this->sequence->id;
    });

    it('keeps draft text when a step is folded and reveals it in preview', function (): void {
        $step = '[data-sequence-step="'.$this->first.'"]';

        visitAs($this->user, $this->url, 1440, 900)
            ->fill('#title-'.$this->first, 'Call Alex')
            ->keys($step.' [data-fold-step]', 'Enter')->assertMissing('#notes-'.$this->first)
            ->assertValue('#title-'.$this->first, 'Call Alex')->assertVisible('#notes-'.$this->second)
            ->click('[data-preview]')->assertSeeIn($step, 'Call Alex')->click('[data-preview]')
            ->click($step.' [data-fold-step]')->assertVisible('#notes-'.$this->first)->assertNoJavaScriptErrors();
    });

    it('saves every edited title in one request and keeps them on reorder', function (): void {
        visitAs($this->user, $this->url, 1440, 900)
            ->type('#title-'.$this->first, 'Call Alex')->type('#title-'.$this->second, 'Confirm quote')
            ->click('[data-save-draft]')->assertSee('Draft saved')
            ->refresh()->assertValue('#title-'.$this->first, 'Call Alex')->assertValue('#title-'.$this->second, 'Confirm quote')
            ->type('#title-'.$this->first, 'Call Lee')->type('#title-'.$this->second, 'Review terms')
            ->keys('#title-'.$this->second, 'Alt+ArrowUp')->assertVisible('[data-undo]')
            ->click('[data-save-draft]')->assertSee('Draft saved')->assertNoJavaScriptErrors();
        expect(array_column($this->sequence->refresh()->draft->steps, 'title'))->toBe(['Review terms', 'Call Lee']);
    });

    it('floats the save bar clear of the phone tab bar and the last step', function (): void {
        $clear = <<<'JS'
            (() => {
                const bar = document.querySelector('[data-change-bar]').getBoundingClientRect();
                const add = [...document.querySelectorAll('[data-add-step]')].findLast((button) => button.offsetParent).getBoundingClientRect();
                return bar.left > 0 && bar.right < innerWidth && add.bottom <= bar.top
                    && bar.bottom < document.querySelector('.fi-bottom-nav').getBoundingClientRect().top;
            })()
            JS;
        $page = visitAs($this->user, $this->url, 320, 568)->assertVisible('[data-publish]');
        $page->script('Alpine.$data(document.querySelector("[data-sequence-editor]")).scroller.scrollTop = 99999');
        $page->assertScript($clear, true)->assertScript('document.documentElement.scrollWidth', 320)->assertNoJavaScriptErrors();
    });

    it('shows a new step whole above the save bar', function (int $width, int $height): void {
        $clear = <<<'JS'
            (() => {
                const card = document.activeElement.closest('article')?.getBoundingClientRect();
                return !!card && card.bottom <= document.querySelector('[data-change-bar]').getBoundingClientRect().top;
            })()
            JS;
        visitAs($this->user, $this->url, $width, $height)
            ->click('[data-add-step] >> visible=true >> nth=-1')->click('button[data-kind=call] >> visible=true')
            ->assertPresent('[data-sequence-step]:nth-child(3)')->assertScript($clear, true)->assertNoJavaScriptErrors();
    })->with(['desktop' => [1440, 900], 'phone' => [390, 844]]);

    it('keeps writing on a remaining step while removing another', function (): void {
        $notes = '#notes-'.$this->second;
        $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible($notes);
        holdSequenceRequest($page, 'removeStep');
        $page->click('[data-step-actions] >> nth=0')->click('Remove step')
            ->assertScript('!!window.resumeRequest')->type($notes, 'While removing');
        $page->script('window.resumeRequest()');
        $page->assertMissing('#title-'.$this->first)->assertValue($notes, 'While removing')->assertFocused($notes)
            ->click('[data-save-draft]')->assertSee('Draft saved')->refresh()->assertValue($notes, 'While removing')
            ->assertNoJavaScriptErrors();
    });

    it('keeps the first wait in place while it is emptied and after its step moves', function (): void {
        $gap = '#gap-'.$this->first;
        $start = '[data-first-wait] select';
        visitAs($this->user, $this->url, 1440, 900)
            ->assertValue($start, 'now')->assertMissing($gap)->select($start, 'business')->assertValue($gap, '2')
            ->type($gap, '3')->click('[data-save-draft]')->assertSee('Draft saved')
            ->refresh()->assertValue($gap, '3')->assertValue($start, 'business')
            ->type($gap, '')->assertVisible($gap)->type($gap, '5')->assertValue($gap, '5')
            ->keys('#title-'.$this->first, 'Alt+ArrowDown')->assertVisible('[data-undo]')
            ->type($gap, '0')->click('#title-'.$this->second)->assertVisible($gap)->assertNoJavaScriptErrors();
    });

    it('keeps the newly selected step and its caret while moving another', function (): void {
        $notes = '#notes-'.$this->second;
        $page = visitAs($this->user, $this->url, 1440, 900)
            ->type('#title-'.$this->second, 'Review terms')->type('#title-'.$this->first, 'Call Lee');
        holdSequenceRequest($page, 'moveStep');
        $page->keys('#title-'.$this->first, 'Alt+ArrowDown')->assertScript('!!window.resumeRequest')
            ->type($notes, 'Pending quote');
        $page->script('document.activeElement.setSelectionRange(4, 4); window.resumeRequest()');
        $page->assertVisible('[data-undo]')->assertValue($notes, 'Pending quote')->assertFocused($notes)
            ->assertScript('document.activeElement.selectionStart', 4)
            ->assertScript('Alpine.$data(document.activeElement).selected', $this->second)
            ->keys(':focus', 'x')->assertValue($notes, 'Pendxing quote')->assertNoJavaScriptErrors();
    });

    it('rolls back a failed drag before the next edit', function (): void {
        $first = '[data-sequence-step="'.$this->first.'"]';
        $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible($first);
        holdSequenceRequest($page, 'moveStep');
        $page->page()->locator($first.' [data-handle]')->dragTo($page->page()->locator('#notes-'.$this->second), ['steps' => 20]);
        $page->assertScript('!!window.failRequest');
        $page->script('window.failRequest()');
        $page->assertSee('Check your connection and try again.')->assertPresent($first.':first-child')
            ->assertDisabled('[data-save-draft]')->click('.fi-no-notification-close-btn')
            ->type('#title-'.$this->first, 'Call Alex')->click('[data-save-draft]')->assertSee('Draft saved')
            ->refresh()->assertPresent($first.':first-child')->assertValue('#title-'.$this->first, 'Call Alex');
    });

    it('leaves preview when discarding changes for an empty draft', function (): void {
        $page = visitAs($this->user, $this->url, 1440, 900)->type('#title-'.$this->first, 'Call Alex')
            ->click('[data-preview]')->assertSee('Call Alex');
        resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, 'steps' => []], $this->sequence->revision);
        $page->click('[data-save-draft]')->click('Discard my changes')->assertMissing('[data-preview]')
            ->assertVisible('[data-add-step]')->click('[data-add-step]')->click('[data-kind="task"]:visible')
            ->assertFocused('[data-step-title]')->assertNoJavaScriptErrors();
    });

    it('cancels Back without losing the editor history entry', function (): void {
        $page = visitAs($this->user, $this->path.'?search=Trial', 1440, 900)->click('Trial follow-up')
            ->type('#title-'.$this->first, 'Call Alex');
        $page->script('window.entry = history.state.alpine.snapshotIdx; window.confirm = () => ++window.prompts > 1; window.prompts = 0');
        $page->back()->assertScript('window.prompts', 1)->assertPathIs($this->url)->assertQueryStringHas('search', 'Trial')
            ->assertScript('history.state.alpine.snapshotIdx === window.entry')
            ->assertValue('#title-'.$this->first, 'Call Alex')->back()->assertPathIs($this->path)
            ->assertValue('#sequence-search', 'Trial')->assertScript('window.prompts', 2)->assertNoJavaScriptErrors();
    });
});

it('publishes email, call, email without sending', function (): void {
    $page = visitAs($this->user, $this->path.'?search=Trial', 1440, 900)
        ->click('Trial follow-up')->assertPathIs($this->path.'/'.$this->sequence->id)
        ->click('[data-add-step]')->click('[data-kind="email"]:visible')
        ->type('[data-step-title]', 'Share proposal')
        ->click('[data-add-step]')->click('[data-kind="email"]:visible')
        ->click('[data-insert-step]')->click('[data-sequence-step] [data-kind="call"]:visible')
        ->assertSee('Step 3')->type('[data-sequence-step]:nth-child(2) textarea', 'Check the budget')
        ->click('[data-tab="settings"]')->select('#sequence-timezone', 'Europe/Berlin')
        ->click('[data-tab="steps"]')->assertValue('[data-sequence-step]:nth-child(2) textarea', 'Check the budget')
        ->click('[data-tab="recipients"]')->assertSeeIn('[data-no-enrollments]', __('sequences::editor.publish_first'))
        ->click('[data-tab="steps"]')->keys('[data-publish]', 'Enter')->assertSeeIn('[data-live-panel]', 'Version 1 is published')->assertFocused('[data-live-status]')
        ->click('[data-tab="recipients"]')->assertSeeIn('[data-no-enrollments]', __('sequences::progress.empty'))
        ->click('[data-live-status]')->click('[data-enable]')->assertAttribute('[data-enable]', 'wire:key', 'enable-on')->assertAttribute('[data-enable]', 'aria-checked', 'true')
        ->refresh()->assertValue('[data-step-title] >> nth=0', 'Share proposal')
        ->click('.fi-record-breadcrumb-link')->assertPathIs($this->path)
        ->assertFocused('[data-open-sequence]')->assertValue('#sequence-search', 'Trial')
        ->assertSeeIn('[data-sequence-status]', __('sequences::editor.on'))->assertNoJavaScriptErrors();

    expect($page->script('Array.from(document.querySelectorAll("[data-preview-kind]"), el => el.dataset.previewKind)'))
        ->toBe(['email', 'call', 'email']);
    $definition = SequenceVersion::query()->sole()->definition;
    expect(array_column($definition->steps, 'mode'))->toBe(['reminder', 'reminder', 'reminder'])
        ->and(array_column($definition->steps, 'gap'))->toBe([0, 2, 2])
        ->and($definition->timezone)->toBe('Europe/Berlin');
});

it('stops offering to publish once an edit is put back by hand', function (): void {
    [$call, $mail] = [(string) Str::ulid(), (string) Str::ulid()];
    $sequence = resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, 'steps' => [
        ['id' => $call, 'kind' => 'call', 'title' => 'Call'],
        ['id' => $mail, 'kind' => 'email', 'title' => 'Mail', 'subject' => 'Offer', 'body' => '<p>See <a href="https://example.com">the offer</a> today</p>'],
    ]], $this->sequence->revision);
    resolve(PublishSequence::class)->execute($this->user, $sequence, $sequence->revision);
    $body = "[data-body=\"$mail\"] .sequence-field";

    visitAs($this->user, $this->path.'/'.$sequence->id, 1440, 900)->assertMissing('[data-publish]')
        ->type("#title-$call", 'Call Alex')->assertVisible('[data-publish]')
        ->type("#title-$call", 'Call')->assertMissing('[data-publish]')->assertMissing('[data-save-draft]')
        ->select('[data-first-wait] select', 'business')->assertVisible('[data-publish]')
        ->select('[data-first-wait] select', 'now')->assertMissing("#gap-$call")->assertMissing('[data-publish]')
        ->select('[data-first-wait] select', 'business')->type("#gap-$call", '0')->assertVisible('[data-publish]')
        ->click("#title-$call")->assertValue('[data-first-wait] select', 'now')->assertMissing('[data-publish]')
        ->select('[data-step-mode]', 'automatic')->assertVisible('[data-publish]')->assertSee(__('sequences::editor.automatic_hint'))
        ->select('[data-step-mode]', 'reminder')->assertDontSee(__('sequences::editor.automatic_hint'))->assertMissing('[data-publish]')
        ->keys("#title-$call", 'Alt+ArrowDown')->assertVisible('[data-publish]')
        ->keys("#title-$call", 'Alt+ArrowUp')->assertMissing('[data-publish]')
        ->keys($body, 'End')->keys($body, 'x')->assertVisible('[data-publish]')
        ->click('[data-save-draft]')->assertSee('Unpublished changes')
        ->refresh()->assertVisible('[data-publish]')->click($body)
        ->keys($body, 'End')->keys($body, 'Backspace')->assertMissing('[data-publish]')->assertVisible('[data-save-draft]')
        ->click('[data-save-draft]')->assertMissing('[data-save-draft]')->assertMissing('[data-publish]')
        ->assertNoJavaScriptErrors();
    expect($sequence->refresh()->hasUnpublishedChanges())->toBeFalse()
        ->and(SequenceVersion::query()->count())->toBe(1);
});

it('keeps the caret on the edited step across keyboard and pointer moves, undo and stale recovery', function (): void {
    $page = visitAs($this->user, $this->path.'/'.$this->sequence->id, 1440, 900)
        ->click('[data-add-step]')->click('[data-kind="call"]:visible')
        ->click('[data-add-step]')->click('[data-kind="task"]:visible')
        ->assertFocused('[data-sequence-step]:nth-child(2) [data-step-title]')
        ->click('[data-publish]')->assertSee('Published v1')
        ->type('[data-sequence-step]:first-child textarea', 'Ask about renewal');
    $id = $page->script('document.querySelector("[data-sequence-step]").dataset.sequenceStep');
    $row = '[data-sequence-step="'.$id.'"]';
    $notes = $row.' textarea';
    $page->script('document.activeElement.setSelectionRange(4, 4)');
    $page->keys($notes, 'Alt+ArrowDown')
        ->assertPresent($row.':last-child')->assertFocused($notes)->assertScript('document.activeElement.selectionStart', 4)
        ->click('[data-undo]')->assertPresent($row.':first-child')->assertFocused($notes)
        ->assertScript('document.activeElement.selectionStart', 4);

    $page->page()->locator($row.' [data-handle]')->dragTo($page->page()->locator('[data-sequence-step]:last-child textarea'), ['steps' => 20]);
    $page->assertPresent($row.':last-child')->assertVisible('[data-undo]')->assertFocused($notes)
        ->assertScript('document.activeElement.selectionStart', 4)->assertValue($notes, 'Ask about renewal');

    $first = SequenceVersion::query()->sole();
    $snapshot = $first->definition->toArray();
    resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Autumn renewal'], $this->sequence->refresh()->revision);
    $page->click('[data-save-draft]')->assertSee('Autumn renewal')->assertValue($notes, 'Ask about renewal')
        ->assertFocused($notes)->assertScript('document.activeElement.selectionStart', 4)
        ->click('[data-replace]')->assertSee('Unpublished changes')->assertFocused($notes)
        ->assertScript('document.activeElement.selectionStart', 4)
        ->refresh()->assertValue($notes, 'Ask about renewal')->assertPresent($row.':last-child')
        ->click('[data-publish]')->assertSee('Published v2')->assertNoJavaScriptErrors();
    expect($first->refresh()->definition->toArray())->toBe($snapshot)
        ->and($this->sequence->refresh()->publishedVersion->definition->steps[1]->id)->toBe($id);
});

it('keeps the writing field in view below the sticky header when moving and undoing on a short screen', function (): void {
    $steps = array_map(static fn (string $kind): array => [
        'id' => (string) Str::ulid(), 'kind' => $kind, 'title' => ucfirst($kind),
    ], ['email', 'call', 'email']);
    resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, 'steps' => $steps], $this->sequence->revision);
    $row = '[data-sequence-step="'.$steps[1]['id'].'"]';
    $notes = $row.' textarea';
    $scroll = 'document.querySelector(".fi-layout").scrollTop';
    $inView = <<<'JS'
        (() => {
            const field = document.activeElement;
            const { left, top, bottom, width } = field.getBoundingClientRect();
            return [top + 1, bottom - 1].every(y => document.elementFromPoint(left + width / 2, y) === field);
        })()
        JS;
    $page = visitAs($this->user, $this->path.'/'.$this->sequence->id, 1280, 720)
        ->type($notes, 'Confirm the proposal');
    $page->script('document.activeElement.scrollIntoView({ block: "nearest" }); document.activeElement.setSelectionRange(7, 7)');
    $page->assertScript($inView);

    foreach (['Alt+ArrowDown' => ':last-child', 'Alt+ArrowUp' => ':first-child'] as $keys => $position) {
        $page->keys($notes, $keys)->assertPresent($row.$position)->assertFocused($notes)
            ->assertScript('document.activeElement.selectionStart', 7)->assertScript($inView);
        $offset = $page->script($scroll);
        $page->click('[data-undo]')->assertPresent($row.':nth-child(2)')->assertFocused($notes)
            ->assertScript('document.activeElement.selectionStart', 7)->assertScript($inView)->assertScript($scroll, $offset);
    }

    $page->assertValue($notes, 'Confirm the proposal')->assertNoJavaScriptErrors();
});

it('keeps typing during a save dirty until the new text is saved', function (): void {
    $page = visitAs($this->user, $this->path.'/'.$this->sequence->id, 1440, 900)
        ->click('[data-add-step]')->click('[data-kind="email"]:visible')
        ->type('[data-sequence-step] textarea', 'Schedule');
    $page->script(<<<'JS'
        const field = document.querySelector('[data-sequence-step] textarea');
        const editor = Livewire.find(field.closest('[wire\\:id]').getAttribute('wire:id'));
        const stop = editor.$interceptMessage('saveDraft', ({ onSend }) => onSend(() => {
            stop();
            field.value += ' a demo';
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }));
        JS);
    $page->click('[data-save-draft]')
        ->assertValue('[data-sequence-step] textarea', 'Schedule a demo')
        ->assertSee('Unsaved changes')->assertEnabled('[data-save-draft]');
    expect($this->sequence->refresh()->draft->steps[0]->notes)->toBe('Schedule');
    $page->click('[data-save-draft]')->assertSee('Draft saved')
        ->refresh()->assertValue('[data-sequence-step] textarea', 'Schedule a demo')->assertNoJavaScriptErrors();
});

it('keeps an interrupted save editable and lets the author retry', function (): void {
    $page = visitAs($this->user, $this->path.'/'.$this->sequence->id, 1440, 900)
        ->click('[data-add-step]')->click('[data-kind="call"]:visible')
        ->type('[data-step-title]', 'Review the quote');
    holdSequenceRequest($page, 'saveDraft');
    $page->click('[data-save-draft]')->assertScript('!!window.failRequest');
    $page->script('window.failRequest()');
    $page->assertSee('Check your connection and try again.')
        ->assertValue('[data-step-title]', 'Review the quote')->assertEnabled('[data-save-draft]')
        ->click('.fi-no-notification-close-btn');
    expect($this->sequence->refresh()->draft->steps)->toBe([]);
    $page->click('[data-save-draft]')->assertSee('Draft saved')->assertDontSee('Check your connection and try again.')
        ->refresh()->assertValue('[data-step-title]', 'Review the quote');
});

it('shows a change approved in the chat panel at once and keeps the publish button beside the panel', function (): void {
    Queue::fake();
    $this->actingAs($this->user);
    Filament::setTenant($this->user->currentWorkspace);
    [$first, $second] = [(string) Str::ulid(), (string) Str::ulid()];
    $sequence = resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Trial follow-up', 'steps' => [
        ['id' => $first, 'title' => 'Call', 'kind' => 'call'], ['id' => $second, 'title' => 'Confirm', 'kind' => 'task'],
    ]], $this->sequence->revision);
    $conversation = ChatBrowser::seedConversation($this->user, $this->user->currentWorkspace->id, 'Trial wording');
    resolve(SaveSequenceTool::class)->setConversationId($conversation)->setTurnId((string) Str::ulid())->handle(new Request(['records' => [[
        'sequence_id' => $sequence->id, 'name' => 'Pilot follow-up', 'revision' => $sequence->revision, 'steps' => [
            ['id' => $first, 'title' => 'Call', 'kind' => 'call'], ['id' => $second, 'title' => 'Confirm the pilot', 'kind' => 'task'],
        ],
    ]]]));

    visitAs($this->user, $this->path.'/'.$sequence->id, 1440, 900)
        ->click('button[aria-label="Ask '.config('chat.assistant_name').'"]')
        ->click('[data-chat-side-panel] button[aria-label="View history"]')
        ->click('[data-chat-side-panel] span[title="Trial wording"]')
        ->assertSeeIn('[data-chat-side-panel]', 'Internal task: Confirm the pilot')
        ->assertValue('#title-'.$second, 'Confirm')
        ->click('[data-chat-side-panel] .chat-button-primary:visible')
        ->assertValue('#title-'.$second, 'Confirm the pilot')
        ->assertVisible('[data-sequence-step="'.$second.'"] [data-just-changed]')
        ->assertMissing('[data-sequence-step="'.$first.'"] [data-just-changed]')
        ->assertSeeIn('.fi-topbar', 'Pilot follow-up')
        ->assertScript('document.querySelector("[data-publish]").getBoundingClientRect().right < document.querySelector("[data-chat-side-panel]").getBoundingClientRect().left')
        ->assertNoJavaScriptErrors();
});

it('saves what is typed in the editor before a message reaches the assistant', function (): void {
    Queue::fake();
    $id = (string) Str::ulid();
    $sequence = resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Trial follow-up', 'steps' => [
        ['id' => $id, 'title' => 'Call', 'kind' => 'call'],
    ]], $this->sequence->revision);
    $composer = '[data-chat-side-panel] [data-chat-composer] [contenteditable=true]';

    visitAs($this->user, $this->path.'/'.$sequence->id, 1440, 900)
        ->fill('#title-'.$id, 'Call the buyer')->assertSee('Unsaved changes')
        ->click('button[aria-label="Ask '.config('chat.assistant_name').'"]')
        ->assertSeeIn('[data-chat-side-panel] [data-chat-empty-greeting]', 'Ask for a change to this sequence')
        ->type($composer, 'Shorten step 1')->keys($composer, 'Enter')
        ->assertSeeIn('[data-chat-side-panel]', 'Shorten step 1')
        ->assertDontSee('Unsaved changes')
        ->assertNoJavaScriptErrors();

    expect($sequence->refresh()->draft->steps[0]->title)->toBe('Call the buyer');
    Queue::assertPushed(ProcessChatMessage::class, static fn (ProcessChatMessage $job): bool => ($job->pageContext['id'] ?? null) === $sequence->id);
});

it('picks two values for a record change with plain clicks and saves them', function (): void {
    $regions = resolve(CreateCustomAttribute::class)->execute($this->user, [
        'name' => 'Regions', 'code' => 'regions', 'type' => 'multi-select', 'entity_type' => 'opportunity',
        'options' => [['name' => 'North'], ['name' => 'South'], ['name' => 'West']],
    ])->options->pluck('id', 'name')->map(strval(...));
    resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, 'steps' => [[
        'id' => (string) Str::ulid(), 'kind' => 'update', 'title' => 'Set the regions', 'mode' => 'automatic',
        'entity' => 'opportunity', 'changes' => ['name' => 'Annual renewal'],
    ]]], $this->sequence->revision);
    $field = '[data-change="custom_attributes.regions"]';

    $page = visitAs($this->user, $this->path.'/'.$this->sequence->id, 1440, 900)
        ->select('[data-add-change]', 'custom_attributes.regions')->assertVisible("$field [data-change-clears]");
    holdSequenceRequest($page, 'setChange');
    $page->click("$field label:has([value='{$regions['North']}'])")->click("$field label:has([value='{$regions['West']}'])");
    $page->script('window.resumeRequest()');
    $page->assertMissing("$field [data-change-clears]")->click('[data-save-draft]')->assertSee('Draft saved')
        ->refresh()->assertCount("$field input:checked", 2);

    resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Autumn renewal'], $this->sequence->refresh()->revision);
    $page->fill('[data-change="name"] [data-change-value]', 'Typed and dropped')->assertVisible('[data-save-draft]')
        ->fill('[data-change="name"] [data-change-value]', 'Annual renewal')->assertMissing('[data-save-draft]')
        ->fill('[data-change="name"] [data-change-value]', 'Typed and dropped')->click('[data-save-draft]')
        ->click('Discard my changes')->assertValue('[data-change="name"] [data-change-value]', 'Annual renewal')->assertNoJavaScriptErrors();

    expect($this->sequence->refresh()->draft->steps[0]->changes['custom_attributes']['regions'])->toEqualCanonicalizing([$regions['North'], $regions['West']]);
});

it('returns to the selected reminder on a phone and previews unsaved text without editing the draft', function (): void {
    $fits = 'document.querySelector(".fi-layout").scrollWidth <= document.querySelector(".fi-layout").clientWidth';
    $page = visitAs($this->user, $this->path.'/'.$this->sequence->id, 390, 844)
        ->click('[data-add-step]')->click('[data-kind="task"]:visible')
        ->assertFocused('[data-step-title]')->type('[data-step-title]', str_repeat('Quarterly renewal ', 12))
        ->type('[data-sequence-step] textarea', 'Confirm dates with operations')->assertFocused('[data-sequence-step] textarea');
    $page->script('document.activeElement.setSelectionRange(7, 7)');
    $page->click('[data-preview]')->assertSee('Confirm dates with operations')->assertAttributeMissing('[data-preview]', 'aria-pressed')->assertScript($fits)
        ->click('[data-preview]')->assertFocused('[data-sequence-step] textarea')->assertScript('document.activeElement.selectionStart', 7)
        ->click('All steps')->assertFocused('[id^="summary-"]')->assertScript($fits)
        ->click('[id^="summary-"]')->assertValue('[data-sequence-step] textarea', 'Confirm dates with operations')
        ->click('[data-tab="settings"]')->assertScript($fits)
        ->click('[data-tab="steps"]')->assertVisible('[data-step-title]')->assertNoJavaScriptErrors();
    expect($this->sequence->refresh()->draft->steps)->toBe([]);
});
