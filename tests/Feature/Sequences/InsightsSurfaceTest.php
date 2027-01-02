<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Export;
use App\Models\Opportunity;
use Dom\HTMLDocument;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Tools\Sequences\ListSequenceRunsTool;
use Relaticle\Chat\Tools\Sequences\SequenceReportTool;
use Relaticle\Sequences\Filament\Exports\RunExporter;
use Relaticle\Sequences\Filament\Widgets\WeeklyStartsChart;
use Relaticle\Sequences\Livewire\ExportRuns;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Spatie\SimpleExcel\SimpleExcelReader;

mutates(SequenceReportQuery::class, RunExporter::class, ExportRuns::class, WeeklyStartsChart::class);

beforeEach(sequenceReportFixture());

beforeEach(function (): void {
    ($this->publish)();
    [$this->early] = ($this->enroll)(($this->record)('Early renewal', 'eve@example.test'));
    $this->travelTo('2027-01-05 09:00:00');
    [$this->answered, $this->silent, $gone] = ($this->enroll)(...array_map(
        fn (string $name): Opportunity => ($this->record)("$name renewal", "$name@example.test"), ['answered', 'silent', 'gone'],
    ));
    ($this->due)();
    foreach ([$this->answered, $this->silent] as $row) {
        ($this->command)($row, ['command' => 'sent', 'at' => '2027-01-05T09:00:00Z']);
    }
    ($this->history)($this->answered, 'replied');
    ($this->states)([$this->answered->id => 'replied']);
    Opportunity::query()->whereKey($gone->target_id)->delete();
    $this->range = ['from' => '2027-01-05', 'to' => '2027-01-05'];
    $this->input = ['sequence_id' => $this->sequence->id, ...$this->range];
    $this->withToken($this->owner->createToken('Reports', ['read'])->plainTextToken);
    auth()->forgetGuards();
    $this->mcp = fn (string $tool): array => $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $this->input]])->assertOk()->json('result.structuredContent.data');
    $this->chat = function (string $tool, bool $lookup = true): string {
        ($this->as)($this->owner);

        return (string) resolve($tool)->handle(new Request([...$this->input, ...($lookup ? ['lookup' => true] : [])]));
    };
});

it('gives the app, REST, MCP and Rela the same rates, steps, weeks and owners for the same days', function (): void {
    $numbers = static fn (array $report): array => [
        ...Arr::only($report, ['filters', 'runs', 'deleted', 'reply_rate', 'contact_rate', 'steps', 'weeks']),
        'owners' => array_map(static fn (array $owner): array => Arr::except($owner, ['url']), $report['owners']),
    ];

    $rest = $numbers($this->getJson("/api/v1/sequences/{$this->sequence->id}/report?".http_build_query($this->range))->assertOk()->json('data'));
    $mcp = $numbers(($this->mcp)('sequence-report-tool')[0]);
    $chat = $numbers(json_decode(($this->chat)(SequenceReportTool::class), true, flags: JSON_THROW_ON_ERROR)['data'][0]);
    $app = $numbers(($this->list)($this->range)->viewData('report'));

    expect($app['reply_rate'])->toBe(['count' => 1, 'of' => 2])
        ->and($app['contact_rate'])->toBe(['count' => 1, 'of' => 2])
        ->and([$app['runs'], $app['deleted']])->toBe([2, 1])
        ->and($rest)->toEqualCanonicalizing($app)->and($mcp)->toEqualCanonicalizing($app)->and($chat)->toEqualCanonicalizing($app);
});

it('lists the runs that started on the same days on REST, MCP and Rela', function (): void {
    $expected = collect([$this->answered->id, $this->silent->id])->sort()->values()->all();

    $rest = $this->getJson('/api/v1/sequences/runs?'.http_build_query($this->input))->assertOk()->json('data.*.id');
    $mcp = array_column(($this->mcp)('list-sequence-runs-tool'), 'id');
    $chat = array_column(json_decode(($this->chat)(ListSequenceRunsTool::class), true, flags: JSON_THROW_ON_ERROR)['data'], 'id');

    expect([$rest, $mcp, $chat])->toBe([$expected, $expected, $expected]);
});

it('shows both numbers of a rate on the card of Rela, and says when no mailbox could see a reply', function (): void {
    $connected = ($this->chat)(SequenceReportTool::class, false);
    DB::table('connected_accounts')->update(['status' => 'disconnected']);
    $alone = ($this->chat)(SequenceReportTool::class, false);
    $value = static fn (string $card, string $label): ?string => collect(Arr::dot(json_decode($card, true, flags: JSON_THROW_ON_ERROR)))
        ->pipe(static fn ($flat) => $flat->get(preg_replace('/label$/', 'value', (string) $flat->search($label))));

    expect($value($connected, 'Reply rate'))->toBe('50% · 1 of 2 people who got an email replied')
        ->and($value($connected, 'Contact rate'))->toBe('50% · Contact made with 1 of 2 people who started')
        ->and($value($alone, 'Reply rate'))->toBe('No mailbox is connected, so replies cannot be found.');
});

it('exports exactly the runs the list shows and never one whose record was deleted', function (): void {
    Storage::fake('local');
    ($this->as)($this->owner);
    $exported = function (array $filters, string $search = ''): array {
        livewire(ExportRuns::class, ['sequenceId' => $this->sequence->id, 'filters' => $filters, 'search' => $search])->callAction('export')->assertHasNoErrors()->assertActionNotMounted();
        $export = Export::query()->latest('id')->firstOrFail();

        return SimpleExcelReader::create($export->getFileDisk()->path($export->getFilePath().'.xlsx'), 'xlsx')->getRows()->all();
    };
    $ids = static fn (array $rows): array => collect($rows)->pluck('ID')->sort()->values()->all();

    foreach ([[[], ''], [$this->range, ''], [['outcome' => 'replies'], ''], [['status' => 'finished', 'owner' => $this->owner->id], ''], [[], 'silent']] as [$filters, $search]) {
        $listed = ($this->list)($filters)->set('search', $search)->viewData('rows')->pluck('id')->sort()->values()->all();
        expect($ids($exported($filters, $search)))->toBe($listed)->not->toBeEmpty();
    }
    $rows = $exported($this->range);
    $answered = collect($rows)->firstWhere('ID', $this->answered->id);

    expect(json_encode($rows, JSON_THROW_ON_ERROR))->not->toContain('gone')
        ->and(Arr::only($answered, ['Record', 'Email address', 'Owner', 'Status', 'Why it ended', 'Emails sent']))
        ->toEqual(['Record' => 'answered renewal', 'Email address' => 'answered@example.test', 'Owner' => 'Olivia Owner', 'Status' => 'Replied', 'Why it ended' => 'Replied', 'Emails sent' => 1]);
});

it('offers the export only to a member who may export data', function (WorkspaceRole $role, bool $offered): void {
    $member = ($this->member)('Casey Colleague', $role);
    ($this->as)($member);

    $button = livewire(ExportRuns::class, ['sequenceId' => $this->sequence->id, 'filters' => []]);

    expect($member->can('exportAny', Opportunity::class))->toBe($offered);
    $offered ? $button->assertActionVisible('export') : $button->assertActionHidden('export');
})->with([[WorkspaceRole::Admin, true], [WorkspaceRole::Viewer, false]]);

it('shows as many rows as the total of all runs says, with and without a date range', function (): void {
    $waiting = ($this->record)('Waiting renewal');
    $signal = (string) Str::ulid();
    DB::table('sequence_signals')->insert(['id' => $signal, 'workspace_id' => $this->workspace->id, 'kind' => 'stage_changed', 'event_id' => $signal, 'source' => 'web', 'data' => '{}', 'occurred_at' => now(), 'created_at' => now()]);
    Proposal::query()->create(['workspace_id' => $this->workspace->id, 'sequence_id' => $this->sequence->id, 'version_id' => $this->sequence->published_version_id, 'signal_id' => $signal,
        'target_type' => 'opportunity', 'target_id' => $waiting->id, 'state' => Proposal::OPEN, 'detail' => ['event' => 'record_created', 'field' => null, 'from' => null, 'to' => null, 'source' => 'web', 'actor_id' => null], 'matched_at' => now()]);

    foreach ([[[], 4], [$this->range, 2], [['from' => '2027-01-05'], 2], [['to' => '2027-01-04'], 1]] as [$range, $expected]) {
        $list = ($this->list)($range);
        $page = HTMLDocument::createFromString($list->html(), LIBXML_NOERROR, 'UTF-8');

        expect((int) $page->querySelector('[data-total=all] span')->textContent)->toBe($expected)
            ->and($page->querySelectorAll('aside [data-target]')->length)->toBe($expected);
    }
});

it('names each rate, says what it counts, and shows no reply numbers while no reply could be found', function (): void {
    $connected = ($this->list)($this->range)->html();
    $unsent = ($this->list)(['to' => '2027-01-04'])->html();
    DB::table('connected_accounts')->update(['status' => 'disconnected']);
    $alone = ($this->list)($this->range)->html();
    $read = static fn (string $html, string $part): string => trim((string) preg_replace('/\s+/', ' ', (string) HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->querySelector($part)?->textContent));

    expect($read($connected, '[data-rate=reply_rate]'))->toBe('Reply rate 50% 1 of 2 people who got an email replied')
        ->and($read($connected, '[data-rate=contact_rate]'))->toBe('Contact rate 50% Contact made with 1 of 2 people who started')
        ->and($read($connected, "[data-step-result='$this->first']"))->toBe('1 · Send the offer 2 1 of 2')
        ->and($read($connected, "[data-step-result='$this->second']"))->toEndWith('no email')
        ->and($read($connected, '[data-weekly-chart] tbody td:last-child'))->toBe('1')
        ->and($read($unsent, '[data-rate=reply_rate]'))->toStartWith('Reply rate')->toEndWith('No email was sent yet.')->not->toContain('%')
        ->and($read($unsent, "[data-step-result='$this->first']"))->toBe('1 · Send the offer 1')
        ->and($read($unsent, '[data-weekly-chart] tbody td:last-child'))->not->toBe('0')
        ->and($read($alone, '[data-rate=reply_rate]'))->toEndWith('No mailbox is connected, so replies cannot be found.')
        ->and($read($alone, "[data-step-result='$this->first']"))->toBe('1 · Send the offer 2');
});

it('says there is nothing to count for days on which nobody started, and keeps the totals when only the outcome has no match', function (): void {
    ($this->list)(['from' => '2026-01-01', 'to' => '2026-02-01'])
        ->assertSee(__('sequences::insights.empty'))->assertDontSeeHtml('data-total="emails_sent"');

    ($this->list)(['outcome' => 'bounces'])
        ->assertDontSee(__('sequences::insights.empty'))->assertSeeHtml('data-total="emails_sent"');
});

it('draws the weeks of the report and leaves the replies out when no mailbox could see one', function (): void {
    $chart = static function (array $weeks): array {
        $widget = livewire(WeeklyStartsChart::class, ['weeks' => $weeks]);

        return [(fn (): array => $this->getCachedData())->call($widget->instance()), $widget->html()];
    };
    [$data, $html] = $chart(($this->report)()['weeks']);
    DB::table('connected_accounts')->update(['status' => 'disconnected']);
    [$alone] = $chart(($this->report)()['weeks']);

    expect($data['labels'])->toBe(['Jan 4'])
        ->and(array_column($data['datasets'], 'data', 'label'))->toBe(['Replied' => [1], 'Started' => [3]])
        ->and(array_column($alone['datasets'], 'data', 'label'))->toBe(['Started' => [3]])
        ->and($html)->toContain('<td>3</td>', '<td>1</td>');
});
