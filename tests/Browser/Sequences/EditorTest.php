<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;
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

describe('saved draft', function (): void {
    beforeEach(function (): void {
        $this->first = (string) Str::ulid();
        $this->second = (string) Str::ulid();
        $this->sequence = resolve(SaveSequence::class)->execute($this->user, $this->sequence, [
            'name' => $this->sequence->name,
            'steps' => [
                ['id' => $this->first, 'title' => 'Call', 'kind' => 'task'],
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
            ->assertVisible('[data-save-state=saved]')
            ->refresh()->assertValue('#title-'.$this->first, 'Call Alex')->assertValue('#title-'.$this->second, 'Confirm quote')
            ->type('#title-'.$this->first, 'Call Lee')->type('#title-'.$this->second, 'Review terms')
            ->keys('#title-'.$this->second, 'Alt+ArrowUp')->assertVisible('[data-undo]')
            ->assertVisible('[data-save-state=saved]')->assertNoJavaScriptErrors();
        expect(array_column($this->sequence->refresh()->draft->steps, 'title'))->toBe(['Review terms', 'Call Lee']);
    });

    it('keeps the actions under the tabs and off the page on a phone', function (): void {
        $page = visitAs($this->user, $this->url, 320, 568)->assertVisible('[data-publish]')
            ->assertScript('document.documentElement.scrollWidth', 320);
        $page->script('Alpine.$data(document.querySelector("[data-sequence-editor]")).scroller.scrollTop = 99999');
        $page->assertScript(<<<'JS'
            (() => {
                const add = [...document.querySelectorAll('[data-add-step]')].findLast((button) => button.offsetParent).getBoundingClientRect();
                return add.bottom <= document.querySelector('.fi-bottom-nav').getBoundingClientRect().top;
            })()
            JS)->assertNoJavaScriptErrors();
    });

    it('shows a new step whole', function (int $width, int $height): void {
        $clear = <<<'JS'
            (() => {
                const card = document.activeElement.closest('article')?.getBoundingClientRect();
                const tabs = document.querySelector('.fi-bottom-nav');
                return !!card && card.bottom <= (tabs?.offsetParent || tabs?.offsetHeight ? tabs.getBoundingClientRect().top : innerHeight);
            })()
            JS;
        visitAs($this->user, $this->url, $width, $height)
            ->click('[data-add-step] >> visible=true >> nth=-1')->click('button[data-kind=task] >> visible=true')
            ->assertPresent('[data-sequence-step]:nth-child(3)')->assertScript($clear, true)->assertNoJavaScriptErrors();
    })->with(['desktop' => [1440, 900], 'phone' => [390, 844]]);

    it('opens the step menu whole when its button sits near the window edge', function (): void {
        $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible('#notes-'.$this->second);
        $edge = $page->script('Math.round([...document.querySelectorAll("[data-add-step]")].findLast((button) => button.offsetParent).getBoundingClientRect().bottom)');

        $page->resize(1440, $edge + 40)->click('[data-add-step] >> visible=true >> nth=-1')->assertVisible('button[data-kind=task] >> visible=true')
            ->assertScript(<<<'JS'
                (() => {
                    const panel = [...document.querySelectorAll('.fi-dropdown-panel')].find((candidate) => candidate.getClientRects().length > 0);
                    const box = panel.getBoundingClientRect();
                    return panel.scrollHeight <= panel.clientHeight && box.top >= 0 && box.bottom <= innerHeight;
                })()
                JS)->assertNoJavaScriptErrors();
    });

    it('keeps writing on a remaining step while removing another', function (): void {
        $notes = '#notes-'.$this->second;
        $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible($notes);
        holdSequenceRequest($page, 'removeStep');
        $page->click('[data-step-actions] >> nth=0')->click('Remove step')
            ->assertScript('!!window.resumeRequest')->type($notes, 'While removing');
        $page->script('window.resumeRequest()');
        $page->assertMissing('#title-'.$this->first)->assertValue($notes, 'While removing')->assertFocused($notes)
            ->assertVisible('[data-save-state=saved]')->refresh()->assertValue($notes, 'While removing')
            ->assertNoJavaScriptErrors();
    });

    it('keeps the first wait in place while it is emptied and after its step moves', function (): void {
        $gap = '#gap-'.$this->first;
        $start = '[data-first-wait] select';
        visitAs($this->user, $this->url, 1440, 900)
            ->assertValue($start, 'now')->assertMissing($gap)->select($start, 'business')->assertValue($gap, '2')
            ->type($gap, '3')->assertVisible('[data-save-state=saved]')
            ->refresh()->assertValue($gap, '3')->assertValue($start, 'business')
            ->type($gap, '')->assertVisible($gap)->type($gap, '5')->assertValue($gap, '5')
            ->keys('#title-'.$this->first, 'Alt+ArrowDown')->assertVisible('[data-undo]')
            ->type($gap, '0')->click('#title-'.$this->second)->assertMissing($gap)
            ->assertSeeIn("[data-sequence-step='$this->first']", 'Starts')->assertVisible('[data-save-state=saved]')->assertNoJavaScriptErrors();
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
            ->assertVisible('[data-save-state=saved]')->click('.fi-no-notification-close-btn')
            ->type('#title-'.$this->first, 'Call Alex')->assertVisible('[data-save-state=saved]')
            ->refresh()->assertPresent($first.':first-child')->assertValue('#title-'.$this->first, 'Call Alex');
    });

    it('leaves preview when discarding changes for an empty draft', function (): void {
        $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible('#title-'.$this->first);
        resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, 'steps' => []], $this->sequence->revision);
        $page->type('#title-'.$this->first, 'Call Alex')->click('[data-preview]')->assertSee('Call Alex')
            ->click('Discard my changes')->assertMissing('[data-preview]')
            ->assertVisible('[data-add-step]')->click('[data-add-step]')->click('[data-kind="task"]:visible')
            ->assertFocused('[data-step-title]')->assertNoJavaScriptErrors();
    });
});

it('publishes email, task, email without sending', function (): void {
    $page = visitAs($this->user, $this->path.'?search=Trial', 1440, 900)
        ->click('Trial follow-up')->assertPathIs($this->path.'/'.$this->sequence->id)
        ->click('[data-add-step]')->click('[data-kind="email"]:visible')
        ->type('[data-step-title]', 'Share proposal')
        ->click('[data-add-step]')->click('[data-kind="email"]:visible')
        ->click('[data-insert-step]')->click('[data-sequence-step] [data-kind="task"]:visible')
        ->assertSee('Step 3')->type('[data-sequence-step]:nth-child(2) textarea', 'Check the budget')
        ->click('[data-tab="settings"]')->select('#sequence-timezone', 'Europe/Berlin')
        ->click('[data-tab="steps"]')->assertValue('[data-sequence-step]:nth-child(2) textarea', 'Check the budget')
        ->click('[data-tab="recipients"]')->assertSeeIn('[data-no-enrollments]', __('sequences::editor.publish_first'))
        ->click('[data-tab="steps"]')->keys('[data-publish]', 'Enter')->assertSeeIn('[data-save-state]', 'Published v1')->assertFocused('[data-turn-on]')
        ->click('[data-tab="recipients"]')->assertSeeIn('[data-no-enrollments]', __('sequences::progress.empty'))
        ->click('[data-live-status]')->click('[data-enable]')->assertAttribute('[data-enable]', 'wire:key', 'enable-on')->assertAttribute('[data-enable]', 'aria-checked', 'true')
        ->refresh()->assertValue('[data-step-title] >> nth=0', 'Share proposal')
        ->click('.fi-record-breadcrumb-link')->assertPathIs($this->path)
        ->assertFocused('[data-open-sequence]')->assertValue('#sequence-search', 'Trial')
        ->assertSeeIn('[data-sequence-status]', __('sequences::editor.on'))->assertNoJavaScriptErrors();

    expect($page->script('Array.from(document.querySelectorAll("[data-preview-kind]"), el => el.dataset.previewKind)'))
        ->toBe(['email', 'task', 'email']);
    $definition = SequenceVersion::query()->sole()->definition;
    expect(array_column($definition->steps, 'mode'))->toBe(['reminder', 'reminder', 'reminder'])
        ->and(array_column($definition->steps, 'gap'))->toBe([0, 2, 2])
        ->and($definition->timezone)->toBe('Europe/Berlin');
});

it('stops offering to publish once an edit is put back by hand', function (): void {
    [$call, $mail] = [(string) Str::ulid(), (string) Str::ulid()];
    $sequence = resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, 'steps' => [
        ['id' => $call, 'kind' => 'task', 'title' => 'Call'],
        ['id' => $mail, 'kind' => 'email', 'title' => 'Mail', 'subject' => 'Offer', 'body' => '<p>See <a href="https://example.com">the offer</a> today</p>'],
    ]], $this->sequence->revision);
    resolve(PublishSequence::class)->execute($this->user, $sequence, $sequence->revision);
    $body = "[data-body=\"$mail\"] .sequence-field";

    visitAs($this->user, $this->path.'/'.$sequence->id, 1440, 900)->assertMissing('[data-publish]')
        ->type("#title-$call", 'Call Alex')->assertVisible('[data-publish]')
        ->type("#title-$call", 'Call')->assertMissing('[data-publish]')
        ->select('[data-first-wait] select', 'business')->assertVisible('[data-publish]')
        ->select('[data-first-wait] select', 'now')->assertMissing("#gap-$call")->assertMissing('[data-publish]')
        ->select('[data-first-wait] select', 'business')->type("#gap-$call", '0')->assertVisible('[data-publish]')
        ->click("#title-$call")->assertValue('[data-first-wait] select', 'now')->assertMissing('[data-publish]')
        ->select('[data-step-mode]', 'automatic')->assertVisible('[data-publish]')->assertSee(__('sequences::editor.automatic_hint'))
        ->select('[data-step-mode]', 'reminder')->assertDontSee(__('sequences::editor.automatic_hint'))->assertMissing('[data-publish]')
        ->keys("#title-$call", 'Alt+ArrowDown')->assertVisible('[data-publish]')
        ->keys("#title-$call", 'Alt+ArrowUp')->assertMissing('[data-publish]')
        ->keys($body, 'End')->keys($body, 'x')->assertVisible('[data-publish]')
        ->assertVisible('[data-save-state=saved]')->assertSee('Saved, not published')
        ->refresh()->assertVisible('[data-publish]')->click($body)
        ->keys($body, 'End')->keys($body, 'Backspace')->assertMissing('[data-publish]')
        ->assertVisible('[data-save-state=saved]')->assertMissing('[data-publish]')
        ->assertNoJavaScriptErrors();
    expect($sequence->refresh()->hasUnpublishedChanges())->toBeFalse()
        ->and(SequenceVersion::query()->count())->toBe(1);
});

it('keeps the caret on the edited step across keyboard and pointer moves, undo and stale recovery', function (): void {
    $page = visitAs($this->user, $this->path.'/'.$this->sequence->id, 1440, 900)
        ->click('[data-add-step]')->click('[data-kind="task"]:visible')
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
    $page->assertVisible('[data-save-state=saved]');
    resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Autumn renewal'], $this->sequence->refresh()->revision);
    $page->keys(':focus', 'x')->assertSee('Autumn renewal')->assertValue($notes, 'Ask xabout renewal')
        ->assertFocused($notes)->assertScript('document.activeElement.selectionStart', 5)
        ->click('[data-replace]')->assertSee('Saved, not published')->assertFocused($notes)
        ->assertScript('document.activeElement.selectionStart', 5)
        ->refresh()->assertValue($notes, 'Ask xabout renewal')->assertPresent($row.':last-child')
        ->click('[data-publish]')->assertSee('Published v2')->assertNoJavaScriptErrors();
    expect($first->refresh()->definition->toArray())->toBe($snapshot)
        ->and($this->sequence->refresh()->publishedVersion->definition->steps[1]->id)->toBe($id);
});

it('keeps the writing field in view below the sticky header when moving and undoing on a short screen', function (): void {
    $steps = array_map(static fn (string $kind): array => [
        'id' => (string) Str::ulid(), 'kind' => $kind, 'title' => ucfirst($kind),
    ], ['email', 'task', 'email']);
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

it('shows a change approved in the chat panel at once and keeps the publish button beside the panel', function (): void {
    Queue::fake();
    $this->actingAs($this->user);
    Filament::setTenant($this->user->currentWorkspace);
    [$first, $second] = [(string) Str::ulid(), (string) Str::ulid()];
    $sequence = resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Trial follow-up', 'steps' => [
        ['id' => $first, 'title' => 'Call', 'kind' => 'task'], ['id' => $second, 'title' => 'Confirm', 'kind' => 'task'],
    ]], $this->sequence->revision);
    $conversation = ChatBrowser::seedConversation($this->user, $this->user->currentWorkspace->id, 'Trial wording');
    resolve(SaveSequenceTool::class)->setConversationId($conversation)->setTurnId((string) Str::ulid())->handle(new Request(['records' => [[
        'sequence_id' => $sequence->id, 'name' => 'Pilot follow-up', 'revision' => $sequence->revision, 'steps' => [
            ['id' => $first, 'title' => 'Call', 'kind' => 'task'], ['id' => $second, 'title' => 'Confirm the pilot', 'kind' => 'task'],
        ],
    ]]]));

    visitAs($this->user, $this->path.'/'.$sequence->id, 1440, 900)
        ->click('button[aria-label="Ask '.config('chat.assistant_name').'"]')
        ->click('[data-chat-side-panel] button[aria-label="View history"]')
        ->click('[data-chat-side-panel] span[title="Trial wording"]')
        ->assertSeeIn('[data-chat-side-panel]', 'Task: Confirm the pilot')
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
        ['id' => $id, 'title' => 'Call', 'kind' => 'task'],
    ]], $this->sequence->revision);
    $composer = '[data-chat-side-panel] [data-chat-composer] [contenteditable=true]';

    $page = visitAs($this->user, $this->path.'/'.$sequence->id, 1440, 900)->assertVisible('#title-'.$id);
    holdSequenceRequest($page, 'saveDraft');
    $page->fill('#title-'.$id, 'Call the buyer')->assertScript('!!window.resumeRequest')
        ->click('button[aria-label="Ask '.config('chat.assistant_name').'"]')
        ->assertSeeIn('[data-chat-side-panel] [data-chat-empty-greeting]', 'Ask for a change to this sequence')
        ->type($composer, 'Shorten step 1')->keys($composer, 'Enter');
    Queue::assertNothingPushed();
    $page->script('window.resumeRequest()');
    $page->assertSeeIn('[data-chat-side-panel] [data-send-state=sent]', 'Shorten step 1')
        ->assertVisible('[data-save-state=saved]')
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
    $page->assertMissing("$field [data-change-clears]")->assertVisible('[data-save-state=saved]')
        ->refresh()->assertCount("$field input:checked", 2)
        ->fill('[data-change="name"] [data-change-value]', 'Typed and dropped')->assertVisible('[data-save-state=saving]')
        ->fill('[data-change="name"] [data-change-value]', 'Annual renewal')->assertVisible('[data-save-state=saved]');

    resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Autumn renewal'], $this->sequence->refresh()->revision);
    $page->fill('[data-change="name"] [data-change-value]', 'Typed and dropped')
        ->click('Discard my changes')->assertValue('[data-change="name"] [data-change-value]', 'Annual renewal')->assertNoJavaScriptErrors();

    expect($this->sequence->refresh()->draft->steps[0]->changes['custom_attributes']['regions'])->toEqualCanonicalizing([$regions['North'], $regions['West']]);
});

it('reads as plain text in preview, down to the last value typed and the parts still empty', function (): void {
    [$email, $note, $change] = array_map(fn (): string => (string) Str::ulid(), range(1, 3));
    resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, 'steps' => [
        ['id' => $email, 'kind' => 'email', 'title' => 'Send the offer', 'body' => '<p>Hi {{recipient.first_name}},</p>'],
        ['id' => $note, 'kind' => 'note', 'title' => 'Log the offer', 'mode' => 'automatic'],
        ['id' => $change, 'kind' => 'update', 'title' => 'Rename the opportunity', 'mode' => 'automatic', 'entity' => 'opportunity', 'changes' => ['name' => 'Annual renewal', 'custom_attributes' => ['close_date' => null]]],
    ]], $this->sequence->revision);
    $value = "[data-record-changes='$change'] [data-change='name'] [data-change-value]";
    $read = "[data-read-changes='$change']";

    visitAs($this->user, $this->path.'/'.$this->sequence->id, 1440, 900)
        ->assertMissing($read)->fill($value, 'Autumn renewal')->click('[data-preview]')
        ->assertSeeIn($read, 'Autumn renewal')->assertSeeIn($read, 'Close Date Cleared')->assertMissing($value)
        ->assertScript('[...document.querySelectorAll(".is-editor-empty")].map((text) => text.dataset.placeholder).join()', 'No subject yet,No text yet')
        ->click('[data-variable-chip="recipient.first_name"]')->click('[data-preview]')
        ->assertVisible($value)->assertScript('document.querySelectorAll("[data-variable-fallback]:not([hidden])").length', 0)->assertNoJavaScriptErrors();
});

it('keeps the step in view in its place when preview opens and closes', function (): void {
    $steps = array_map(fn (int $number): array => ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => "Follow-up $number", 'body' => str_repeat('<p>One more line.</p>', 9)], range(1, 6));
    resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, 'steps' => $steps], $this->sequence->revision);
    $page = visitAs($this->user, $this->path.'/'.$this->sequence->id, 1180, 720);
    $top = 'Math.round(document.querySelector("#title-'.$steps[3]['id'].'").closest("article").getBoundingClientRect().top)';
    $page->script('document.querySelector("#title-'.$steps[3]['id'].'").scrollIntoView({ block: "center" })');
    $before = $page->click('#title-'.$steps[3]['id'])->script($top);

    $page->click('[data-preview]')->assertSee('Exit preview')->assertScript($top, $before)
        ->click('[data-preview]')->assertFocused('#title-'.$steps[3]['id'])->assertScript($top, $before)
        ->click('[data-tab="settings"]')->script('document.querySelector(".fi-layout").scrollTop = 99999');
    $page->click('[data-preview]')->assertScript('document.querySelector("[data-entry]").getBoundingClientRect().top > 0')->assertNoJavaScriptErrors();
});

it('returns to the selected reminder on a phone and previews what was just typed', function (): void {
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
});

it('opens a step at its top on a phone, wherever the list was scrolled', function (): void {
    $steps = array_map(fn (int $number): array => ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => "Follow-up $number", 'body' => str_repeat('<p>One more line.</p>', 30)], range(1, 9));
    resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, 'steps' => $steps], $this->sequence->revision);
    $last = $steps[8]['id'];
    visitAs($this->user, $this->path.'/'.$this->sequence->id, 390, 844)
        ->click("#summary-$last")->assertFocused("#heading-$last")
        ->assertScript('Math.max(document.scrollingElement.scrollTop, document.querySelector(".fi-layout").scrollTop)', 0)
        ->click('[data-preview]')->assertScript("(({ top }) => top > 0 && top < innerHeight / 2)(document.querySelector('#heading-$last').getBoundingClientRect())")
        ->assertNoJavaScriptErrors();
});
