<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CustomAttributes\TaskField;
use App\Features\EmailIntegration;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\Locales;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Tools\Sequences\UpdateSequenceRunTool;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\Sequences\Actions\CopyTemplate;
use Relaticle\Sequences\Actions\PrepareStep;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\ResolveStep;
use Relaticle\Sequences\Actions\ReviewPreparedStep;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Data\Variable;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\SequencesQuery;
use Relaticle\Sequences\Queries\VariableValuesQuery;

mutates(PrepareStep::class, ReviewPreparedStep::class, CopyTemplate::class, PreparedStep::class, Variable::class, VariableValuesQuery::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 14:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    $this->first = (string) Str::ulid();
    $this->second = (string) Str::ulid();
    $this->publish = function (array $steps): void {
        $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Quote follow-up', 'steps' => $steps], 0);
        $this->version = resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
        $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    };
    $this->quoteSteps = [
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote for {{recipient.first_name}}',
            'body' => '<p>Hi {{recipient.first_name}}, your quote is <strong>{{opportunity.amount}}</strong>.</p>'],
        ['id' => $this->second, 'kind' => 'email', 'title' => 'Follow up', 'gap' => 2, 'subject' => 'Your quote, {{recipient.first_name}}',
            'body' => "<p>Hi {{recipient.name}}, the quote of {{opportunity.amount}} still stands. {{step.$this->first.result|No reply yet}}</p>"],
    ];
    $this->person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'custom_attributes' => ['emails' => ['lee@northwind.test']]]);
    $this->opportunity = Opportunity::factory()->for($this->workspace)->create([
        'name' => 'Northwind renewal', 'contact_id' => $this->person->id, 'custom_attributes' => ['amount' => 100],
    ]);
    $this->enroll = function (?Opportunity $opportunity = null, ?People $person = null): Enrollment {
        $opportunity ??= $this->opportunity;
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$opportunity->id => 'opportunity'])
            ->call('recipient', $opportunity->id, ($person ?? $this->person)->id)->call('start')->assertHasNoErrors();

        return Enrollment::query()->where('target_id', $opportunity->id)->sole();
    };
    $this->description = fn (Task $task): string => (string) $task->customAttributeValues()
        ->whereRelation('customAttribute', 'code', TaskField::DESCRIPTION->value)->sole()->getValue();
    $this->logSent = function (Enrollment $enrollment): void {
        resolve(ResolveStep::class)->execute($this->owner, $enrollment, $enrollment->run->step_id, new StepOutcome('sent', now()), (string) Str::ulid());
    };
    $this->recipients = fn (Enrollment $enrollment): Testable => livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id]);
    $this->amount = fn (): CustomAttribute => CustomAttribute::query()->where('entity_type', 'opportunity')->where('code', 'amount')->sole();
    $this->held = function (array $second = []): Enrollment {
        ($this->publish)([$this->quoteSteps[0], [...$this->quoteSteps[1], ...$second]]);
        $enrollment = ($this->enroll)();
        $this->artisan('sequences:run-due')->assertSuccessful();
        ($this->logSent)($enrollment);
        $this->opportunity->update(['custom_attributes' => ['amount' => 120]]);
        $this->travelTo('2027-01-06 14:00:00');
        $this->artisan('sequences:run-due')->assertSuccessful();

        return $enrollment->refresh();
    };
    $this->surface = fn (string $surface): Closure => sequenceSurface($this, $this->owner, $surface);
});

it('refreshes a name but protects a quote', function (): void {
    ($this->publish)($this->quoteSteps);
    Mail::fake();
    $enrollment = ($this->enroll)();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->description)(Task::sole()))->toContain('Quote for Lee', 'Hi Lee, your quote is <strong>$100.00</strong>.');
    ($this->logSent)($enrollment);

    $this->person->update(['name' => 'Leigh Park']);
    $this->opportunity->update(['custom_attributes' => ['amount' => 120]]);
    $this->travelTo('2027-01-06 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();

    $held = $enrollment->refresh()->prepared[$this->second];
    $changedPaths = array_keys($held['changes']);
    expect($changedPaths)->toBe(['opportunity.amount'])
        ->and(Task::count())->toBe(1)
        ->and(Run::sole()->state)->toBe('failed');

    $progress = livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id])
        ->assertSee('$100.00')->assertSee('$120.00')->assertSee('Held for review');
    $progress->call('review', $enrollment->id, $this->second, $held['hold'])->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();

    $enrollment->refresh();
    $task = Task::query()->where('title', 'Follow up')->sole();
    expect(($this->description)($task))->toContain('Re: Quote for Leigh', 'Hi Leigh Park, the quote of $120.00 still stands. Email logged')
        ->and($enrollment->baselines['opportunity.amount']['text'])->toBe('$100.00')
        ->and($enrollment->prepared[$this->second]['accepted']['opportunity.amount']['text'])->toBe('$120.00')
        ->and($enrollment->prepared[$this->first]['body'])->toContain('Hi Lee,')
        ->and(Run::sole()->state)->toBe('open');
    $this->assertDatabaseCount('emails', 0);
    Mail::assertNothingOutgoing();
});

it('escapes a record value once and never resolves it as a variable or markup', function (): void {
    ($this->publish)($this->quoteSteps);
    $this->person->update(['name' => '{{opportunity.amount}} <b onclick="x()">Bold</b> & Co']);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->opportunity->id => 'opportunity'])
        ->call('recipient', $this->opportunity->id, $this->person->id);
    $shown = $dialog->viewData('previews')[$this->opportunity->id]->rendered[$this->second];
    expect($shown->body)->toContain('&#123;&#123;opportunity.amount&#125;&#125; &lt;b onclick=&quot;x()&quot;&gt;Bold&lt;/b&gt; &amp; Co')
        ->not->toContain('<b', '&amp;amp;', '&amp;lt;');
    $dialog->assertDontSeeHtml('<b onclick')->call('start')->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    ($this->logSent)(Enrollment::sole());
    $this->travelTo('2027-01-06 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();

    $prepared = Enrollment::sole()->prepared[$this->second];
    expect($prepared['body'])->toBe('<p>Hi &#123;&#123;opportunity.amount&#125;&#125; &lt;b onclick=&quot;x()&quot;&gt;Bold&lt;/b&gt; &amp; Co, the quote of $100.00 still stands. Email logged</p>')
        ->and($prepared['subject'])->toBe('Re: Quote for {{opportunity.amount}}')
        ->and(($this->description)(Task::query()->where('title', 'Follow up')->sole()))->not->toContain('<b', 'onclick="');
});

it('preserves zero and false and uses a fallback only for a missing value', function (): void {
    $flag = resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Renewal confirmed', 'type' => 'toggle', 'entity_type' => 'opportunity']);
    $notes = resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Discount', 'type' => 'number', 'entity_type' => 'opportunity']);
    ($this->publish)([[
        'id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote {{opportunity.amount}}',
        'body' => "<p>Confirmed: {{opportunity.$flag->code}}. Discount: {{opportunity.$notes->code|none agreed}}. Close: {{opportunity.close_date|to be agreed}}.</p>",
    ]]);
    $this->opportunity->update(['custom_attributes' => ['amount' => 0, $flag->code => false, $notes->code => 0]]);
    $enrollment = ($this->enroll)();
    $this->artisan('sequences:run-due')->assertSuccessful();

    $prepared = $enrollment->refresh()->prepared[$this->first];
    expect($prepared['subject'])->toBe('Quote $0.00')
        ->and($prepared['body'])->toBe('<p>Confirmed: No. Discount: 0. Close: to be agreed.</p>')
        ->and(array_keys($enrollment->baselines))->toEqualCanonicalizing(['opportunity.amount', "opportunity.$flag->code", "opportunity.$notes->code", 'opportunity.close_date']);
});

it('holds a missing value with a reason and never substitutes an address or a sender', function (): void {
    ($this->publish)([[
        'id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'For {{recipient.email}}',
        'body' => '<p>{{sender.name}} will send {{opportunity.close_date}} to {{recipient.email}}.</p>',
    ]]);
    $this->person->update(['custom_attributes' => ['emails' => ['lee@northwind.test', 'lee.park@contoso.test']]]);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->opportunity->id => 'opportunity'])
        ->call('recipient', $this->opportunity->id, $this->person->id);
    $preview = $dialog->viewData('previews')[$this->opportunity->id];
    expect($preview->disposition())->toBe('review')
        ->and(implode(' ', $preview->reasons))->toContain('Close Date', 'Choose an address');
    $dialog->assertSee('1 needs review')->set("rows.{$this->opportunity->id}.address", 'lee@northwind.test');
    $this->opportunity->update(['custom_attributes' => ['close_date' => '2027-02-01']]);
    $dialog->call('select', $this->opportunity->id)->assertSee('1 ready')->call('start')->assertHasNoErrors();

    $this->person->update(['custom_attributes' => ['emails' => ['lee.park@contoso.test', 'lee@northwind.test']]]);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $prepared = Enrollment::sole()->prepared[$this->first];
    expect($prepared['subject'])->toBe('For lee@northwind.test')
        ->and($prepared['body'])->toBe('<p>Olivia Owner will send Feb 1, 2027 to lee@northwind.test.</p>');
});

it('asks for the open choice instead of blaming the record for an empty recipient', function (): void {
    ($this->publish)([['id' => $this->first, 'kind' => 'email', 'title' => 'Say hello', 'subject' => 'Hi', 'body' => '<p>Hi {{recipient.name}}</p>']]);
    $alone = Opportunity::factory()->for($this->workspace)->create(['name' => 'Contoso expansion', 'contact_id' => null]);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [
        $this->opportunity->id => 'opportunity', $alone->id => 'opportunity', $this->person->id => 'people',
    ])->assertSee('Enroll 1 of 3');
    $previews = $dialog->viewData('previews');
    expect($previews[$this->opportunity->id]->reasons)->toBe(['Choose a person'])
        ->and($previews[$alone->id]->reasons)->toHaveCount(1)->each->toContain('Full name', 'is empty');

    $dialog->call('recipient', $this->opportunity->id, $this->person->id)->assertSee('Enroll 2 of 3')
        ->call('remove', $alone->id)->assertDontSee('Enroll 2 of');
});

it('previews a mixed selection with each record’s own values', function (): void {
    ($this->publish)($this->quoteSteps);
    $alex = People::factory()->for($this->workspace)->create(['name' => 'Alex Kim']);
    $expansion = Opportunity::factory()->for($this->workspace)->create(['name' => 'Contoso expansion', 'contact_id' => $alex->id, 'custom_attributes' => ['amount' => 2500.5]]);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [
        $this->opportunity->id => 'opportunity', $expansion->id => 'opportunity', $alex->id => 'people',
    ])->call('recipient', $this->opportunity->id, $this->person->id)->call('recipient', $expansion->id, $alex->id);

    $previews = $dialog->viewData('previews');
    expect($previews[$this->opportunity->id]->rendered[$this->first]->body)->toContain('Hi Lee', '$100.00')->not->toContain('Alex', '2,500')
        ->and($previews[$expansion->id]->rendered[$this->first]->body)->toContain('Hi Alex', '$2,500.50')->not->toContain('Lee', '$100.00')
        ->and($previews[$expansion->id]->rendered[$this->second]->pending)->toBe(["step.$this->first.result"])
        ->and($previews[$alex->id]->disposition())->toBe('review')
        ->and(implode(' ', $previews[$alex->id]->reasons))->toContain('Amount');
    $dialog->assertSee('2 ready')->assertSee('1 needs review')->call('select', $expansion->id)
        ->assertSee('$2,500.50')->assertDontSee('$100.00')->assertSee('No reply yet');
});

it('holds a removed field and tells duplicate labels apart', function (): void {
    $twin = resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Seats', 'type' => 'number', 'entity_type' => 'opportunity']);
    $twin->forceFill(['name' => 'Amount'])->save();
    $catalog = resolve(VariableValuesQuery::class)->catalog($this->workspace);
    expect($twin->code)->not->toBe('amount')
        ->and($catalog['opportunity.amount']->label)->toBe($catalog["opportunity.$twin->code"]->label)
        ->and($catalog['opportunity.amount']->detail)->not->toBe($catalog["opportunity.$twin->code"]->detail);
    ($this->publish)([[
        'id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote',
        'body' => "<p>{{opportunity.amount}} for {{opportunity.$twin->code}} seats.</p>",
    ]]);
    $this->opportunity->update(['custom_attributes' => ['amount' => 100, $twin->code => 12]]);
    $enrollment = ($this->enroll)();
    expect($enrollment->baselines['opportunity.amount']['text'])->toBe('$100.00')
        ->and($enrollment->baselines["opportunity.$twin->code"]['text'])->toBe('12');

    $twin->forceFill(['active' => false])->save();
    $this->artisan('sequences:run-due')->assertSuccessful();
    $held = $enrollment->refresh()->prepared[$this->first];
    expect($held['reasons'])->toHaveCount(1)->and(array_keys($held['changes']))->toBe(["opportunity.$twin->code"])
        ->and(Task::count())->toBe(0)->and(Run::sole()->state)->toBe('failed');
    ($this->recipients)($enrollment)->assertSee('Opportunity › Amount was removed.')->assertSee('Approved');

    expect(fn () => resolve(SaveSequence::class)->execute($this->owner, $this->sequence, [
        'name' => 'Quote follow-up', 'steps' => $this->sequence->draft->toArray()['steps'],
    ], $this->sequence->revision))->toThrow(ValidationException::class);
});

it('holds a cleared quote and keeps multiline text and markup as text', function (): void {
    $terms = resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Terms', 'type' => 'textarea', 'entity_type' => 'opportunity']);
    ($this->publish)([[
        'id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Terms: {{opportunity.'.$terms->code.'}}',
        'body' => '<p>{{opportunity.'.$terms->code.'}}</p><p>{{opportunity.amount}}</p>',
    ]]);
    $this->opportunity->update(['custom_attributes' => ['amount' => 100, $terms->code => "Net 30\n<script>alert(1)</script>"]]);
    $enrollment = ($this->enroll)();
    $shown = resolve(PrepareStep::class)->execute($this->owner, $enrollment, $this->first);
    expect($shown->held())->toBeFalse()
        ->and($shown->subject)->toBe('Terms: Net 30 <script>alert(1)</script>')
        ->and($shown->body)->toBe("<p>Net 30<br />\n&lt;script&gt;alert(1)&lt;/script&gt;</p><p>\$100.00</p>");

    $this->opportunity->update(['custom_attributes' => ['amount' => null]]);
    $held = resolve(PrepareStep::class)->execute($this->owner, $enrollment->refresh(), $this->first);
    expect($held->changedPaths())->toBe(['opportunity.amount'])
        ->and($held->changes['opportunity.amount'])->toMatchArray(['approved' => '$100.00', 'current' => null])
        ->and($held->revision)->toBe($shown->revision)
        ->and($enrollment->refresh()->prepared[$this->first]['body'])->toBe($shown->body);
});

it('prepares nothing for a deleted recipient or a removed address', function (): void {
    ($this->publish)($this->quoteSteps);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->opportunity->id => 'opportunity'])
        ->call('recipient', $this->opportunity->id, $this->person->id)
        ->set("rows.{$this->opportunity->id}.address", 'lee@northwind.test')->call('start')->assertHasNoErrors();
    $this->person->update(['custom_attributes' => ['emails' => ['lee.park@contoso.test']]]);
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Run::sole()->state)->toBe('failed')->and(Enrollment::sole()->prepared)->toBeNull()->and(Task::count())->toBe(0);

    $this->person->delete();
    expect(fn () => resolve(PrepareStep::class)->execute($this->owner, Enrollment::sole(), $this->first))
        ->toThrow(AuthorizationException::class);
    expect(Enrollment::sole()->prepared)->toBeNull();
});

it('rejects an unknown variable, a variable in a link and a later step’s result', function (string $field, string $value): void {
    ($this->publish)($this->quoteSteps);
    $steps = $this->sequence->draft->toArray()['steps'];
    $steps[0][$field] = $value;
    expect(fn () => resolve(SaveSequence::class)->execute($this->owner, $this->sequence, ['name' => 'Quote follow-up', 'steps' => $steps], $this->sequence->revision))
        ->toThrow(ValidationException::class);
})->with([
    'unknown' => ['subject', 'Hello {{recipient.shoe_size}}'],
    'in a link' => ['body', '<p><a href="https://example.com/{{opportunity.amount}}">Quote</a></p>'],
    'later step' => ['body', '<p>{{step.01jz8x0m6v1b4n7q2r5t8w9y3a.result}}</p>'],
    'two lines' => ['subject', "Quote\nfor you"],
    'long fallback' => ['subject', 'Hello {{recipient.first_name|'.str_repeat('a', Variable::FALLBACK_MAX_LENGTH + 1).'}}'],
]);

it('fills a variable for an attribute whose code has a dash', function (): void {
    resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Profile', 'code' => 'linkedin-url', 'type' => 'text', 'entity_type' => 'people']);
    $this->person->update(['custom_attributes' => ['linkedin-url' => 'https://example.com/lee']]);
    ($this->publish)([['id' => $this->first, 'kind' => 'email', 'title' => 'Say hello', 'subject' => 'Hello', 'body' => '<p>{{recipient.linkedin-url}}</p>']]);
    expect(resolve(PrepareStep::class)->execute($this->owner, ($this->enroll)(), $this->first)->body)->toBe('<p>https://example.com/lee</p>');
});

it('refuses more steps than a sequence holds', function (): void {
    $steps = array_map(static fn (int $index): array => ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => "Task $index"], range(1, Definition::MAX_STEPS + 1));
    expect(fn () => resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Long', 'steps' => $steps], 0))->toThrow(ValidationException::class)
        ->and(resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Long', 'steps' => array_slice($steps, 1)], 0)->draft->steps)->toHaveCount(Definition::MAX_STEPS);
});

it('saves a subject and body from the editor and strips unsafe markup', function (): void {
    ($this->publish)($this->quoteSteps);
    $kept = '<ul><li><p>One</p></li></ul><ol><li><p><s>Two</s></p></li></ol><p>See <a href="https://acme.test/offer" rel="noopener noreferrer nofollow" target="_blank">the offer</a></p>';
    livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id])
        ->assertSee('Insert variable')
        ->set("steps.$this->first.subject", 'Quote {{opportunity.amount|soon}}')
        ->set("steps.$this->first.body", '<p onclick="x()">Hi {{recipient.first_name|there}}</p><script>alert(1)</script>'.$kept.'<p><a href="javascript:alert(1)">Bad</a><img src="x" onerror="x()" /></p>')
        ->call('saveDraft')->assertHasNoErrors();
    $step = $this->sequence->refresh()->draft->steps[0];
    expect($step->subject)->toBe('Quote {{opportunity.amount|soon}}')
        ->and($step->body)->toStartWith('<p>Hi {{recipient.first_name|there}}</p>'.$kept)->toContain('Bad</a>')->not->toContain('javascript:', 'onerror', 'onclick', 'alert(', 'src="x"')
        ->and(array_column($step->variables, 'path'))->toBe(['opportunity.amount'])
        ->and($step->variables[0]['id'])->toBe(CustomAttribute::query()->where('entity_type', 'opportunity')->where('code', 'amount')->sole()->id);
});

it('writes, reads and previews a personalized step the same way outside the app', function (string $surface): void {
    $call = ($this->surface)($surface);

    $saved = $call('SaveSequence', ['records' => [['name' => 'Quote follow-up', 'revision' => 0, 'steps' => [[
        'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote for {{recipient.first_name|there}}',
        'body' => '<p>Your quote is {{opportunity.amount}}.</p><script>alert(1)</script>',
    ]]]]], ['Quote for [Recipient › First name | there]', 'Your quote is [Opportunity › Amount].']);
    $call('PublishSequence', ['records' => [['sequence_id' => $saved['id'], 'revision' => 1, 'accept_starts' => true]]]);
    $read = $call('GetSequence', ['sequence_id' => $saved['id']]);
    $step = $read['published']['steps'][0];
    expect($step['subject'])->toBe('Quote for {{recipient.first_name|there}}')
        ->and($step['body'])->toBe('<p>Your quote is {{opportunity.amount}}.</p>')
        ->and(collect($read['variables'])->firstWhere('path', 'opportunity.amount'))->toMatchArray(['scope' => 'opportunity', 'label' => 'Amount', 'protected' => true]);

    $preview = $call('PreviewEnrollment', ['records' => [[
        'sequence_id' => $saved['id'], 'source_type' => 'opportunity', 'source_id' => $this->opportunity->id, 'recipient_id' => $this->person->id,
    ]]]);
    expect($preview['disposition'])->toBe('start')
        ->and($preview['messages'][$step['id']])->toBe(['subject' => 'Quote for Lee', 'body' => '<p>Your quote is $100.00.</p>', 'pending' => []])
        ->and($preview['protected'])->toBe(['opportunity.amount' => '$100.00']);

    $call('EnrollRecords', ['records' => [$preview['record'] + ['request_id' => 'enroll-quote']]], ['Quote for Lee', 'Your quote is $100.00.']);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->opportunity->update(['custom_attributes' => ['amount' => 120]]);
    $message = $call('ListSequenceRuns', [])['message'];
    resolve(CurrentWorkspace::class)->set($this->workspace);
    expect($message)->toMatchArray(['subject' => 'Quote for Lee', 'body' => '<p>Your quote is $100.00.</p>'])
        ->and(Enrollment::sole()->baselines['opportunity.amount']['text'])->toBe('$100.00');
})->with(['rest', 'mcp', 'chat']);

it('copies a template the member may view into a step and never links to it', function (): void {
    ($this->publish)($this->quoteSteps);
    $shared = EmailTemplate::factory()->for($this->workspace)->shared()->create([
        'name' => 'Quote intro', 'created_by' => User::factory(), 'subject' => 'A quote for {{ name }}',
        'body_html' => '<p>Hi {name}, from <span data-type="mergeTag" data-id="company"></span> on {{ today }}. Call {{ phone number }} or {{ fax }}.</p><script>alert(1)</script>',
    ]);
    $private = EmailTemplate::factory()->for($this->workspace)->create(['created_by' => User::factory()]);
    $editor = livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id])->assertSee('Quote intro')->assertDontSee($private->name)
        ->call('insertTemplate', $this->first, $shared->id)->assertHasNoErrors();
    expect($editor->get("steps.$this->first.subject"))->toBe('A quote for {{recipient.name}}')
        ->and($editor->get("steps.$this->first.body"))->toBe('<p>Hi {{recipient.name}}, from {{company.name}} on {{date.today}}. Call {{recipient.phone_number}} or [fax].</p>');
    $editor->call('saveDraft')->assertHasNoErrors();
    $shared->update(['subject' => 'Changed later']);
    expect($this->sequence->refresh()->draft->steps[0]->subject)->toBe('A quote for {{recipient.name}}');

    $editor->call('insertTemplate', $this->first, $private->id)->assertForbidden();
    $editor->call('insertTemplate', $this->second, $shared->id)->assertHasNoErrors();
    Feature::for(null)->deactivate(EmailIntegration::class);
    livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id])->assertDontSee('Quote intro')
        ->call('insertTemplate', $this->first, $shared->id)->assertNotFound();
});

it('lists and copies only the templates of the current workspace', function (): void {
    ($this->publish)($this->quoteSteps);
    $elsewhere = User::factory()->withWorkspace()->create()->currentWorkspace;
    $foreign = EmailTemplate::factory()->for($elsewhere)->shared()->create(['name' => 'Foreign intro', 'created_by' => User::factory()]);
    $mine = EmailTemplate::factory()->for($elsewhere)->create(['name' => 'Mine elsewhere', 'created_by' => $this->owner->id]);
    $editor = fn (): Testable => livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id]);

    $editor()->assertDontSee('Foreign intro')->assertDontSee('Mine elsewhere')->call('insertTemplate', $this->first, $foreign->id)->assertNotFound();
    $elsewhere->users()->attach($this->owner, ['role' => 'member']);
    $this->actingAs($this->owner = $this->owner->fresh());
    $editor()->assertDontSee('Foreign intro')->assertDontSee('Mine elsewhere')->call('insertTemplate', $this->first, $foreign->id)->assertNotFound();
    $editor()->call('insertTemplate', $this->first, $mine->id)->assertNotFound();
    expect(fn () => resolve(CopyTemplate::class)->execute($this->owner, $foreign->id))->toThrow(ModelNotFoundException::class);
});

it('holds a retired quote even when it has a fallback', function (string $retire): void {
    ($this->publish)([['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote', 'body' => '<p>Your quote: {{opportunity.amount|TBD}}</p>']]);
    $enrollment = ($this->enroll)();
    $retire === 'deleted' ? ($this->amount)()->delete() : ($this->amount)()->forceFill(['active' => false])->save();
    $this->artisan('sequences:run-due')->assertSuccessful();

    $held = $enrollment->refresh()->prepared[$this->first] ?? [];
    expect(Task::count())->toBe(0)
        ->and(Run::sole()->state)->toBe('failed')
        ->and(array_keys($held['changes'] ?? []))->toBe(['opportunity.amount'])
        ->and($held['changes']['opportunity.amount'])->toMatchArray(['approved' => '$100.00', 'current' => null]);
    ($this->recipients)($enrollment)->assertSee('Held for review')->assertSee('$100.00')->assertSeeHtml('data-accept-values');
})->with(['deactivated', 'deleted']);

it('refuses a fallback for an address or a sender and text that only looks like a variable', function (string $surface): void {
    ($this->publish)($this->quoteSteps);
    $call = $surface === 'editor' ? null : ($this->surface)($surface);
    $cases = [
        '<p>To {{recipient.email|someone@example.com}}</p>' => '{{recipient.email}}',
        '<p>From {{sender.name|The team}}</p>' => '{{sender.name}}',
        '<p>Write to {{recipient.emails|us}}</p>' => '{{recipient.emails}}',
        '<p>Hi {{name}}</p>' => '{{name}}',
        '<p>Hi {{Recipient.name}}</p>' => '{{Recipient.name}}',
    ];
    foreach ($cases as $body => $named) {
        if ($surface === 'editor') {
            $editor = livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id])->set("steps.$this->first.body", $body)->call('saveDraft');
            $message = implode(' ', Arr::flatten($editor->errors()->toArray()));
        } else {
            $row = $call('SaveSequence', ['records' => [['name' => 'Refused '.md5($body), 'revision' => 0, 'steps' => [
                ['kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote', 'body' => $body],
            ]]]], refused: true);
            $message = json_encode($row['error'] ?? null, JSON_UNESCAPED_SLASHES);
        }
        expect($message)->toContain($named);
    }
    expect($this->sequence->refresh()->draft->steps[0]->body)->toBe($this->quoteSteps[0]['body'])
        ->and(Sequence::query()->withoutGlobalScopes()->count())->toBe(1);
})->with(['editor', 'rest', 'mcp', 'chat']);

it('previews an earlier step’s result in the recipients view', function (): void {
    ($this->publish)($this->quoteSteps);
    $enrollment = ($this->enroll)();
    $this->artisan('sequences:run-due')->assertSuccessful();
    $preview = fn (): PreparedStep => ($this->recipients)($enrollment)->viewData('progress')['previews'][$this->second];
    expect($preview()->pending)->toBe(["step.$this->first.result"])
        ->and($preview()->bodyPreview)->toContain('data-state="future"');

    ($this->logSent)($enrollment);
    expect($preview()->pending)->toBe([])
        ->and($preview()->bodyPreview)->toContain('data-state="ok" title="Earlier steps › Step 1 result">Email logged</span>');
});

it('shows a held run as held for review wherever its state is read', function (): void {
    $enrollment = ($this->held)();
    $view = ($this->recipients)($enrollment);
    expect(sequenceStatusTotals($view))->toBe(['review' => 1]);
    $view->assertSeeHtml('data-total="review"')
        ->assertSee('Held for review: an approved value changed')->assertDontSee('Task blocked')
        ->set('status', 'failed')->assertDontSee('Northwind renewal')
        ->set('status', 'review')->assertSee('Northwind renewal');
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])
        ->assertSeeInOrder(['Held for review', __('sequences::variables.held_changes')])->assertDontSee(__('sequences::progress.failed'));

    $run = resolve(SequencesQuery::class)->read($this->owner, SequenceOperation::RUNS, ['enrollment_id' => $enrollment->id])['data'][0];
    $update = fn (array $change): string => (string) json_encode(json_decode(resolve(UpdateSequenceRunTool::class)->setTurnId((string) Str::ulid())->handle(new Request(['records' => [[
        'enrollment_id' => $enrollment->id, 'step_id' => $run['step_id'], 'revision' => $run['revision'], ...$change,
    ]]])), true)['error'] ?? null);
    expect($run['state'])->toBe('review_needed');
    foreach ([['command' => 'paused', 'reason' => 'Away'], ['command' => 'reassigned', 'assignee_id' => $this->owner->id], ['command' => 'sent', 'at' => '2027-01-06T14:00:00+00:00']] as $change) {
        expect($update($change))->toContain('held for review', 'owner reviews it in the app')->not->toContain('review_needed', 'planned time');
    }
    expect(PendingAction::count())->toBe(0);
});

it('shows the current reason once a held step is blocked for access', function (): void {
    $terms = resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Terms', 'type' => 'textarea', 'entity_type' => 'opportunity']);
    ($this->publish)([['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Terms', 'body' => "<p>{{opportunity.$terms->code}}</p>"]]);
    $this->opportunity->update(['custom_attributes' => [$terms->code => 'Net 30']]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->opportunity->id => 'opportunity'])
        ->call('recipient', $this->opportunity->id, $this->person->id)
        ->set("rows.{$this->opportunity->id}.address", 'lee@northwind.test')->call('start')->assertHasNoErrors();
    $enrollment = Enrollment::sole();
    $this->opportunity->update(['custom_attributes' => [$terms->code => null]]);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $view = ($this->recipients)($enrollment)->assertSee('This step needs a value before it can continue.')->assertSee('Terms is empty for this record')
        ->assertSee('Held for review: a value is missing');
    expect(sequenceStatusTotals($view))->toBe(['review' => 1]);

    $this->person->update(['custom_attributes' => ['emails' => ['lee.park@contoso.test']]]);
    $view->call('retry', $enrollment->id, $this->first, Run::sole()->expected_event)->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Run::sole()->state)->toBe('failed')
        ->and(Run::sole()->events()->latest('id')->first()->event_key)->toStartWith('blocked:access:');
    $view = ($this->recipients)($enrollment)->assertDontSee('This step needs a value before it can continue.')->assertDontSeeHtml('data-held-step');
    expect(sequenceStatusTotals($view))->toBe(['failed' => 1]);
    $view->assertSee('Check the recipient, the assignee and the owner’s permissions before retrying.');

    $this->person->delete();
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->assertDontSee('Northwind renewal')->assertDontSee('This step needs a value');
});

it('formats frozen text and a hold for the run owner’s locale and translates reasons on read', function (): void {
    $this->owner->update(['locale' => 'de']);
    $terms = resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Terms', 'type' => 'textarea', 'entity_type' => 'opportunity']);
    ($this->publish)([
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote', 'body' => '<p>{{opportunity.amount}} by {{opportunity.close_date}}, sent {{date.today}}</p>'],
        ['id' => $this->second, 'kind' => 'email', 'title' => 'Follow up', 'gap' => 2, 'subject' => 'Quote', 'body' => "<p>{{opportunity.amount}} {{opportunity.$terms->code}} {{step.$this->first.result}}</p>"],
    ]);
    $this->opportunity->update(['custom_attributes' => ['amount' => 100, 'close_date' => '2027-02-01', $terms->code => 'Net 30']]);
    $enrollment = ($this->enroll)();
    expect(app()->getLocale())->toBe('en');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($enrollment->refresh()->prepared[$this->first]['body'])->toContain('100,00', '1. Feb 2027', '4. Jan 2027')->not->toContain('$100.00', 'Feb 1,');

    ($this->logSent)($enrollment);
    $this->opportunity->update(['custom_attributes' => ['amount' => 120, 'close_date' => '2027-02-01', $terms->code => null]]);
    $this->travelTo('2027-01-06 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    $change = $enrollment->refresh()->prepared[$this->second]['changes']['opportunity.amount'];
    expect($change['approved'])->toContain('100,00')->not->toContain('$100')
        ->and($change['current'])->toContain('120,00')->not->toContain('$120')
        ->and(app()->getLocale())->toBe('en');
    ($this->recipients)($enrollment)->assertSee('Terms is empty for this record')->assertSee('Opportunity › Amount');
    Locales::within('de', fn () => ($this->recipients)($enrollment)->assertDontSee('is empty for this record')->assertDontSee('Opportunity › Amount')->assertSee('Terms'));

    $this->opportunity->update(['custom_attributes' => ['amount' => 120, 'close_date' => '2027-02-01', $terms->code => 'Net 30']]);
    $review = fn (): Testable => ($this->recipients)($enrollment)->call('review', $enrollment->id, $this->second, $enrollment->refresh()->prepared[$this->second]['hold']);
    $review()->assertHasErrors('review');
    $review()->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($enrollment->refresh()->prepared[$this->second]['body'])->toContain('120,00', 'E-Mail protokolliert')->not->toContain('Email logged');
});

it('continues on the first click when a changed quote changed back before review', function (): void {
    $enrollment = ($this->held)();
    $hold = $enrollment->prepared[$this->second]['hold'];
    $this->opportunity->update(['custom_attributes' => ['amount' => 100]]);
    ($this->recipients)($enrollment)->call('review', $enrollment->id, $this->second, $hold)->assertHasNoErrors();
    expect(Run::sole()->state)->toBe('waiting');

    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Run::sole()->state)->toBe('open')
        ->and(($this->description)(Task::query()->where('title', 'Follow up')->sole()))->toContain('the quote of $100.00 still stands.')
        ->and($enrollment->refresh()->prepared[$this->second]['accepted'])->toBe([]);
});

it('shows why a review cannot continue when the assignee left', function (): void {
    $member = User::factory()->create(['name' => 'Mika Member', 'current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($member, ['role' => 'member']);
    $enrollment = ($this->held)(['assignee_id' => $member->id]);
    $this->workspace->users()->detach($member);

    ($this->recipients)($enrollment)->call('review', $enrollment->id, $this->second, $enrollment->prepared[$this->second]['hold'])
        ->assertHasErrors('hold')->assertSeeHtml('data-held-step')
        ->assertNotified('Check workspace access, the owner, assignee, recipient and task settings before continuing.');
    expect(Run::sole()->state)->toBe('failed');
});

it('takes a plain text body, shows link addresses on the card and accepts a step that was read', function (string $surface): void {
    $call = ($this->surface)($surface);
    $saved = $call('SaveSequence', ['records' => [['name' => 'Plain follow-up', 'revision' => 0, 'steps' => [
        ['kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote', 'body' => "Hi {{recipient.first_name|there}},\n\nYour quote is ready & waiting.\nCall me."],
        ['kind' => 'email', 'title' => 'Follow up', 'gap' => 2, 'subject' => 'Quote', 'body' => '<p>See <a href="https://example.com/quote">the quote</a>.</p>'],
    ]]]], ['the quote (https://example.com/quote)']);
    $steps = $call('GetSequence', ['sequence_id' => $saved['id']])['draft']['steps'];
    expect($steps[0]['body'])->toBe('<p>Hi {{recipient.first_name|there}},</p><p>Your quote is ready &amp; waiting.<br />Call me.</p>')
        ->and($steps[1]['body'])->toContain('<a href="https://example.com/quote"', '>the quote</a>.</p>');

    $steps[1]['body'] = "<p>{{opportunity.amount}} {{step.{$steps[0]['id']}.result|No reply yet}}</p>";
    $again = $call('SaveSequence', ['records' => [['sequence_id' => $saved['id'], 'name' => 'Plain follow-up', 'revision' => 1, 'steps' => $steps]]]);
    expect($again['error'] ?? null)->toBeNull();
    $again = $call('GetSequence', ['sequence_id' => $saved['id']])['draft']['steps'];
    expect($again[1]['body'])->toBe($steps[1]['body'])
        ->and(array_column($again[1]['variables'], 'path'))->toBe(['opportunity.amount'])
        ->and($again[0]['id'])->toBe($steps[0]['id']);
})->with(['rest', 'mcp', 'chat']);

it('lists every field of a read step in the step schema a strict client checks', function (): void {
    ($this->publish)($this->quoteSteps);
    $this->withToken($this->owner->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);
    auth()->forgetGuards();
    $tools = [];
    $cursor = null;
    do {
        $page = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => array_filter(['cursor' => $cursor])])->assertOk()->json('result');
        $tools = [...$tools, ...$page['tools']];
        $cursor = $page['nextCursor'] ?? null;
    } while ($cursor !== null);
    $step = collect($tools)->firstWhere('name', 'save-sequence-tool')['inputSchema']['properties']['records']['items']['properties']['steps']['items'];
    $read = $this->getJson("/api/v1/sequences/{$this->sequence->id}")->assertOk()->json('data.draft.steps.0');

    $nullable = array_keys(array_filter($step['properties'], static fn (array $field): bool => in_array('null', (array) $field['type'], true)));

    expect($step['additionalProperties'])->toBeFalse()
        ->and(array_diff(array_keys($read), array_keys($step['properties'])))->toBe([])
        ->and(array_diff(array_keys($read, null, true), $nullable))->toBe([]);
});

it('labels the subject of a task in the run owner’s locale', function (): void {
    $this->owner->update(['locale' => 'de']);
    ($this->publish)([$this->quoteSteps[0]]);
    ($this->enroll)();
    $this->artisan('sequences:run-due')->assertSuccessful();

    expect(($this->description)(Task::sole()))
        ->toContain(__('sequences::variables.subject', [], 'de').':')
        ->not->toContain(__('sequences::variables.subject', [], 'en').':');
});

it('keeps an angle bracket a member writes before a variable in a subject as text', function (): void {
    ($this->publish)([[...$this->quoteSteps[0], 'subject' => 'Quote <{{opportunity.name}}> for {{recipient.first_name}}']]);
    ($this->enroll)();
    $this->artisan('sequences:run-due')->assertSuccessful();

    expect(($this->description)(Task::sole()))->toContain('Quote &lt;Northwind renewal&gt; for Lee');
});
